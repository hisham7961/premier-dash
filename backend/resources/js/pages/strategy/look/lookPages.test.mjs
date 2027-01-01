/*
 * What is looked for outside and followed: the words are read before they leave, a weak lead is called one,
 * two sources that disagree both stand there, nobody is told that all is seen, and each reader is shown the
 * acts that are theirs.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { openPage } from '../../../testing/openPage.mjs';
import { strategyCompanies } from '../../../testing/strategy.mjs';

const fixture = (name) => JSON.parse(readFileSync(new URL(`../../../../../../tools/screens/fixtures/strategy/${name}.json`, import.meta.url)));
const RIGHTS = ['strategy.view', 'strategy.view_sources', 'strategy.manage_watchlists', 'strategy.evaluate_sources'];
const AT = '/strategy/companies/7';
const RECORDS = { '/research/runs/1': 'research-runs-one', '/finds/1': 'finds-one', '/watchlists/2': 'watchlists-one', '/watched/4': 'watched-one', '/watch-changes/1': 'watch-changes-one' };
const LISTS = ['research', 'research/runs', 'research/searches', 'finds', 'exclusions', 'watchlists', 'watch-changes', 'coverage', 'choices'];
const answersOf = (over = {}) => ({
    '/strategy/center/companies': strategyCompanies(),
    ...Object.fromEntries(LISTS.map((path) => [`${AT}/${path}`, fixture(path.replaceAll('/', '-'))])),
    ...Object.fromEntries(Object.entries(RECORDS).map(([path, name]) => [`${AT}${path}`, fixture(name)])),
    ...Object.fromEntries(Object.entries(over).map(([path, answer]) => [path.replace(' /', ` ${AT}/`).replace(/^\//, `${AT}/`), answer])),
});
const open = (path, { answers = {}, permissions = RIGHTS, ...over } = {}) => openPage(`/strategy/${path}${path.includes('?') ? '&' : '?'}entity=7`, {
    companies: [{ id: 1, name: 'First Trading' }], selected: [1], permissions, answers: answersOf(answers), ...over,
});
const sent = (page) => page.asked.filter(({ method }) => method !== 'GET').map(({ method, path, body }) => [method, path.replace(AT, ''), body]);
/** The form of a new search opens at the button beside the last ones. */
const askFor = async (page, kind) => { await page.click('Look for something'); await page.fill('What to look for', kind); };
const showWords = (page) => page.fire(page.all('form').find((form) => form.text().includes('Show the words')), 'submit');
const PAGES = ['research', 'research/runs/1', 'finds', 'finds/1', 'exclusions', 'watchlists', 'watchlists/2', 'watched/4', 'coverage'];
const refused = (status, code, en) => new Response(JSON.stringify({ message: en, message_ar: en, problems: [code], details: [{ code, en, ar: en }] }), { status, headers: { 'Content-Type': 'application/json' } });

test('every page is whole in both languages, and no figure drifts in an Arabic sentence', async () => {
    for (const locale of ['en', 'ar']) {
        for (const path of PAGES) {
            const page = await open(path, { locale });
            const text = page.text();
            assert.ok(!/strategy\.(?:look|fetch|parts)\.|undefined|\[object|\bNaN\b|\{\w+\}/.test(text), `${locale} ${path}: ${text.match(/strategy\.\w+\.\S+|undefined|\[object|NaN|\{\w+\}/)?.[0]}`);
            if (locale === 'ar') assert.deepEqual(page.driftingFigures(), [], path);
        }
    }
});

test('the words are shown with where each is from, and leave only when somebody sends them', async () => {
    const page = await open('research', { answers: { 'POST /research/plan': fixture('research-plan'), 'POST /research/runs': { data: fixture('research-runs-one').data, meta: { is_new: true } } } });
    await askFor(page, 'supplier');
    await showWords(page);
    assert.deepEqual(sent(page).map(([, path]) => path), ['/research/plan'], 'a plan sends nothing outside');

    const text = page.text();
    for (const words of ['cosmetics Kuwait', '“cosmetics”: Typed by a person', '“Kuwait”: The name of a country', 'lipstick for 45,000 KWD', 'The words hold a figure or an amount. They were not sent.']) assert.ok(text.includes(words), words);

    await page.click('Start research');
    const [plan, run] = sent(page);
    assert.deepEqual(run[2], plan[2], 'what was read is what is sent');
    assert.equal(page.where().path, '/strategy/research/runs/1');
});

test('a plan that may not begin says why and has no button', async () => {
    const plan = { ...fixture('research-plan').data, may_begin: false, searches: [], addresses: [], stopped: [], problems: [{ code: 'nothing_is_public', en: 'Nothing in the profile is marked as public.', ar: 'لا شيء' }] };
    const page = await open('research', { answers: { 'POST /research/plan': { data: plan } } });
    await askFor(page, 'supplier');
    await showWords(page);
    assert.match(page.text(), /This cannot begin yet[\s\S]*Nothing in the profile is marked as public\./);
    assert.ok(!page.text().includes('Start research'));
});

test('research that waits for money says so and when it goes on, and can be stopped', async () => {
    const run = { ...fixture('research-runs-one').data, state: { code: 'paused', en: 'Paused, and goes on by itself', ar: 'متوقف' }, reason: { code: 'budget_used_up', en: 'The research budget is used up for now.', ar: 'نفدت' }, again_at: '2027-01-01T06:00:00Z' };
    const page = await open('research/runs/1', { answers: { '/research/runs/1': { data: run }, 'POST /research/runs/1/stop': { data: run } } });
    const text = page.text();
    for (const words of ['The research budget is used up for now.', 'Goes on by itself', 'Go on now', '7 of 8', 'Paid', '0.02 USD', 'cosmetics Kuwait']) assert.ok(text.includes(words), words);
    await page.click('Stop');
    await page.click('Stop');
    assert.deepEqual(sent(page), [['POST', '/research/runs/1/stop', {}]]);
});

test('a weak lead is called one, and a fit that is not known is no nought', async () => {
    const page = await open('finds');
    const text = page.text();
    for (const words of ['Strong match (2)', 'Weak lead (1)', 'A weak lead. It stays one until more speaks for it or you confirm it.', 'Not enough is known to say how well it fits.', 'Exploratory', 'For: Its pages are about Cosmetics retail.', 'Against: Only one of its pages was read.']) assert.ok(text.includes(words), words);
    assert.ok(!/: 0 of 100/.test(text));

    await page.click('Weak lead (1)');
    assert.equal(page.where().query.strength, 'weak');
    assert.equal(page.asked.filter(({ path }) => path === `${AT}/finds`).at(-1).query.get('strength'), 'weak');
});

test('two sources that disagree both stand there with their day, and a copy is counted once', async () => {
    const text = (await open('finds/1')).text();
    for (const words of ['Sources disagree', '5.000 KWD', 'market.example.test', 'Published on Dec 1, 2026', '1 copy of the same text was not counted.', 'May be the same as', 'Both name the same register number.', 'in stock', '90.7Out of 100']) assert.ok(text.includes(words), words);
    assert.ok(!text.includes('in_stock'));
});

test('how well a find fits says the day it was worked out', async () => {
    assert.match((await open('finds/1')).text(), /As of Dec 24, 2026\./);
});

test('a find is refused with a reason, and joined and corrected by whoever may', async () => {
    const answer = { data: fixture('finds').data[0] };
    const page = await open('finds/1', { answers: { 'POST /finds/1/reject': answer, 'POST /finds/1/same-as': answer } });
    await page.click('Refuse');
    await page.fill('Reason', 'Another trade');
    await page.click('Refuse');
    await page.click('Same as another');
    assert.match(page.text(), /Type the name of somebody who was found before\./);
    assert.deepEqual(sent(page), [['POST', '/finds/1/reject', { because: 'Another trade' }]]);
});

test('whoever may only look sees what was found and no act, no words that left and no way to research', async () => {
    const only = { permissions: ['strategy.view'] };
    const find = (await open('finds/1', only)).text();
    assert.ok(find.includes('What it rests on'));
    for (const act of ['Refuse', 'Leave out', 'Same as another', 'Correct', 'Follow']) assert.ok(!find.split('\n').includes(act), act);
    const item = (await open('watched/4', only)).text();
    for (const act of ['Look now', 'Stop following', 'Searches for it']) assert.ok(!item.includes(act), act);
    assert.ok(!(await open('watchlists', only)).text().includes('New list'));
    assert.ok(!(await open('exclusions', only)).text().includes('Let in again\n'));
});

test('what is followed stands with now beside before, both days, and its next visit', async () => {
    const text = (await open('watched/4')).text();
    for (const words of ['Velvet Lipstick went from 5.000 to 4.000 KWD, down 20%.', '4.000 KWD', '5.000 KWD', 'in stock', 'Next visit', 'Every 12 hours', 'As the list has it', 'About 60 pages in a month']) assert.ok(text.includes(words), words);
});

test('a list that is longer than what came says how many there are and reads the others', async () => {
    const one = fixture('watched-one');
    const many = (from, n) => Array.from({ length: n }, (_, at) => ({ ...fixture('watch-changes').data[0], id: from + at }));
    const followed = await open('watched/4', { answers: { '/watched/4': { ...one, data: { ...one.data, history: many(100, 50), changes_in_all: 53 } }, '/watch-changes': { ...fixture('watch-changes'), data: many(150, 3) } } });
    assert.match(followed.text(), /50 of 53 are listed here/);
    await followed.click('Show the next ones');
    assert.doesNotMatch(followed.text(), /are listed here/);

    const left = fixture('exclusions');
    const kept = left.data.in_force.find(({ id }) => id !== null);
    const second = { data: { in_force: [{ ...kept, id: 900, name: 'left-out-last' }], lifted: [], kinds: [] }, meta: left.meta };
    const page = await open('exclusions', { answers: { '/exclusions': ({ query }) => (query.get('page') === '2' ? second : { ...left, meta: { ...left.meta, total: left.meta.total + 1 } }) } });
    assert.match(page.text(), /are listed here/);
    await page.click('Show the next ones');
    assert.match(page.text(), /left-out-last/);
    assert.doesNotMatch(page.text(), /are listed here/);
});

test('coverage of nothing followed is said in words and never as nought of nought', async () => {
    const all = fixture('coverage');
    const text = (await open('coverage', { answers: { '/coverage': { data: { ...all.data, stands: [{ ...all.data.stands[0], code: 'suggested', count: 2 }] } } } })).text();
    assert.match(text, /Nothing is followed yet/);
    assert.doesNotMatch(text, /0 of 0/);
});

test('what cannot be seen says when it was tried and when it was seen, and coverage is said of all of it', async () => {
    const text = (await open('coverage')).text();
    for (const words of ['seen on time of 3 followed', 'Cannot be followed', 'The site asks for a check that only a person passes.', 'What nobody follows is not in it']) assert.ok(text.includes(words), words);
    assert.match(text, /\n1 ?seen on time of 3 followed\n/, 'how many were seen, not how many are followed');
    assert.match(text, /1\s*Cannot be followed\n1\s*Not seen yet\n1\s*Seen on time\n3\s*Suggested/);

    // Where each standing holds another number, it is the number of those that were seen.
    const all = fixture('coverage').data;
    const counts = { fresh: 5, cannot: 2, not_seen_yet: 1, suggested: 4 };
    const uneven = (await open('coverage', { answers: { '/coverage': { data: { ...all, stands: all.stands.map((one) => ({ ...one, count: counts[one.code] ?? 0 })) } } } })).text();
    assert.match(uneven, /\n5 ?seen on time of 8 followed\n/);

    const narrowed = (await open('coverage?stands=cannot')).text();
    assert.ok(narrowed.includes('A shop that is gone') && !narrowed.includes('Velvet Lipstick at Lamia'));
});

test('something is paused with a reason and rests until a day, and a refusal is said in the words of the server', async () => {
    const page = await open('watched/4', { answers: { 'POST /watched/4/state': () => refused(422, 'a_day_to_come', 'Choose a day that is still to come.') } });
    await page.click('Let it rest');
    await page.fill('Until', '2026-12-01');
    await page.click('Let it rest');
    assert.deepEqual(sent(page), [['POST', '/watched/4/state', { until: '2026-12-01', state: 'snoozed' }]]);
    assert.match(page.text(), /Choose a day that is still to come\./);
});

test('suggestions stand apart from what is followed, and are taken up where they stand', async () => {
    const page = await open('watchlists/2', { answers: { 'POST /watched/1/state': fixture('watched-one'), 'POST /watched/2/state': fixture('watched-one'), 'POST /watched/3/state': fixture('watched-one') } });
    assert.match(page.text(), /Suggested\n[\s\S]*Not needed[\s\S]*Followed\n[\s\S]*Rules of the list/);
    await page.click('Follow');
    assert.deepEqual(sent(page).map(([, , body]) => body), [{ state: 'watched' }]);
});

test('every list says how much of it was read this month, of its own limit where it has one, and what it is about', async () => {
    const page = await open('watchlists');
    assert.match(page.text(), /Pages read this month: 1 of 300\. Expected in a month: about 85/);
    assert.match(page.text(), /Pages read this month: 0\. Expected in a month: about 0/);
    assert.match(page.text(), /A brand: Rosalie/);
    assert.match(page.text(), /The whole company/);
});

test('a list is made with everything the server asks for', async () => {
    const page = await open('watchlists', { answers: { 'POST /watchlists': { data: fixture('watchlists-one').data } } });
    await page.click('New list');
    await page.fill('Name of the list', 'Rivals');
    await page.click('Make the list');
    assert.deepEqual(sent(page), [['POST', '/watchlists', {
        name: 'Rivals', about: 'company', priority: 'normal', tells_from: 'major', threshold: '5', languages: ['ar', 'en'], countries: [], left_out: [], follows_suggestions: false,
    }]]);
    assert.equal(page.where().path, '/strategy/watchlists/2');
});

test('something is left out with a reason and let in again', async () => {
    const page = await open('exclusions', { answers: { 'POST /exclusions/1/lift': { data: {} } } });
    assert.ok(page.text().includes('A sister of ours') && page.text().includes('No longer left out (1)'));
    await page.click('Let in again');
    assert.deepEqual(sent(page), [['POST', '/exclusions/1/lift', {}]]);
});

test('nothing yet, off and not there are each said in words', async () => {
    const empty = { data: [], meta: { ...fixture('finds').meta, total: 0, strengths: fixture('finds').meta.strengths.map((one) => ({ ...one, count: 0 })) } };
    assert.match((await open('finds', { answers: { '/finds': empty } })).text(), /Nothing has been found yet\. What research finds stands here[^\n]*\nOpen research/);
    assert.match((await open('coverage', { answers: { '/coverage': { data: { ...fixture('coverage').data, items: [] } } } })).text(), /Nothing is followed yet, so there is nothing to see late\./);
    assert.match((await open('finds/1', { answers: { '/finds/1': () => refused(404, 'not_found', 'Not here') } })).text(), /This find is not here/);
});

/*
 * The public presence: what was found stands as a fact, a possible issue or a question, what was not shown is
 * unknown and no nought, a figure says over what it was counted, the law is a link, and nothing is published.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import en from '../../../i18n/strategy/presence.en.js';
import { openPage } from '../../../testing/openPage.mjs';
import { strategyCompanies } from '../../../testing/strategy.mjs';
import { figureOf, lacksOf, lookOf, stretchesOf } from '../../../lib/strategy/presence.js';
import { lawPath } from '../../../lib/strategy/words.js';

const fixture = (name) => JSON.parse(readFileSync(new URL(`../../../../../../tools/screens/fixtures/strategy/${name}.json`, import.meta.url)));
const RIGHTS = ['strategy.view', 'strategy.manage_watchlists', 'strategy.evaluate_sources', 'strategy.prepare', 'strategy.use_ai'];
const AT = '/strategy/companies/7';
const PLACES = {
    '/presence': 'presence', '/presence/sites/1': 'presence-sites-one', '/presence/sites/1/pages': 'presence-sites-one-pages', '/presence/findings': 'presence-findings', '/presence/findings/2': 'presence-findings-one',
    '/presence/evidence': 'presence-evidence', '/presence/channels': 'presence-channels', '/presence/channels/2': 'presence-channels-one', '/presence/channels/3': 'presence-channels-3', '/presence/channels/2/posts': 'presence-channels-one-posts',
    '/presence/channels/3/posts': 'presence-channels-one-posts', '/presence/channels/2/exports': 'presence-channels-one-exports', '/presence/channels/3/exports': 'presence-channels-one-exports', '/presence/mentions': 'presence-mentions',
    '/presence/mentions/1': 'presence-mentions-one', '/presence/score': 'presence-score', '/presence/advice': 'presence-advice', '/presence/advice/1': 'presence-advice-one', '/presence/advice/1/people': 'presence-advice-one-people', '/choices': 'choices',
};
const answersOf = (over) => ({
    '/strategy/center/companies': strategyCompanies(),
    ...Object.fromEntries(Object.entries(PLACES).map(([path, name]) => [`${AT}${path}`, fixture(name)])),
    ...Object.fromEntries(Object.entries(over).map(([path, answer]) => [path.replace(' /', ` ${AT}/`).replace(/^\//, `${AT}/`), answer])),
});
let last = null;
/** One page at a time: one that stays open would go on speaking its own language. */
const open = async (path, { answers = {}, permissions = RIGHTS, ...over } = {}) => {
    last?.close();
    last = await openPage(`/strategy/${path}${path.includes('?') ? '&' : '?'}entity=7`, { companies: [{ id: 1, name: 'First Trading' }], selected: [1], permissions, answers: answersOf(answers), ...over });

    return last;
};
const sent = (page) => page.asked.filter(({ method }) => method !== 'GET').map(({ method, path, body }) => [method, path.replace(AT, ''), body]);
const refused = (status, code, en) => new Response(JSON.stringify({ message: en, message_ar: en, problems: [code], details: [{ code, en, ar: en }] }), { status, headers: { 'Content-Type': 'application/json' } });
const has = (text, words) => { for (const one of words) assert.ok(text.includes(one), one); };
const changed = (name, change) => { const answer = fixture(name); change(answer.data, answer); return answer; };

test('at one glance: how each site answers over how many visits, the worst of it, and why a channel is not read', async () => {
    const text = (await open('presence')).text();
    has(text, ['Our shop', '83%', 'of 6 visits', 'High', '8 pages, all of it', 'Our films', 'This network shows its posts only to somebody who signs in.', '84.6', 'Out of 100', 'Pages of others to look into']);
    has(text, ['Rose shampoo 250 ml is shown at 2.900 KWD', 'Fact', 'Question', 'A question for the compliance center']);
});

test('a site shows its visits with what to mend first beside them, a measurement that is ours and its place, then all that was found, its pages, and competitors', async () => {
    const page = await open('presence/1');
    const text = page.text();
    has(text, ['Counted over 6 visits of ours. What happened between them is not known.', 'It is not what visitors experience.', '1.24 s', 'The place is not written down', 'Not there', 'words for 4 pictures', '2.900 KWD instead of 3.250 KWD', 'Quay Goods', '100% (7 of 7)', 'Nothing is put into a cart, sent or tried out.']);
    for (const [one, other] of [['How it answers', 'What was found'], ['What was found', 'Its pages'], ['Its pages', 'Beside competitors']]) assert.ok(text.indexOf(one) < text.indexOf(other), `${one} before ${other}`);
    // The same finding is in the list below as well: here it stands beside the visits, by itself.
    assert.match(text, /High\nTo mend first\nRose shampoo 250 ml is shown at 2\.900 KWD[^\n]*/);
    for (const [one, other] of [['How it answers', 'To mend first'], ['To mend first', 'How long a page takes']]) assert.ok(text.indexOf(one) >= 0 && text.indexOf(one) < text.indexOf(other), `${one} before ${other}`);
    assert.ok(page.asked.some(({ path, query }) => path === `${AT}/presence/findings` && query.get('place') === '1'));
});

test('a site nobody visited yet claims nothing', async () => {
    const bare = changed('presence-sites-one', (site) => {
        site.availability = { visits: 0, answered: 0, not_known: 0, percent: null, since: null, last_on: null, said: { key: 'x', text: 'Not looked at yet.', text_ar: 'لم يُفحص بعد.' }, days: [], last_failures: [] };
        site.speed = { pages: 0, middle_ms: null, slowest_ms: null, middle_bytes: null, on: null, from: null, said: { key: 'y', text: 'No page was timed yet.', text_ar: 'لم تُقَس أي صفحة بعد.' } };
        Object.assign(site, { walked_at: null, certificate_until: null, tried_at: null });
        site.beside_peers = { measures: [], peers: [], said: { key: 'z', text: 'No competitor with a site is confirmed yet, so there is nothing to compare with.', text_ar: 'لا منافس بعد.' } };
    });
    const text = (await open('presence/1', { answers: { '/presence/sites/1': bare, '/presence/sites/1/pages': { data: [], meta: { total: 0, from: null } }, '/presence/findings': { data: [], meta: { total: 0, page: 1, pages: 1 } } } })).text();
    has(text, ['Not looked at yet.', 'No page was timed yet.', 'It was not read through yet.', 'Nothing is open. The next reading looks again.', 'nothing to compare with']);
    assert.ok(!text.includes('0%'), 'a share nobody measured is no nought');
});

test('a finding is opened with what it rests on, and is set aside only with a reason', async () => {
    const page = await open('presence/1?finding=2', { answers: { 'POST /presence/findings/2/decision': fixture('presence-findings-one') } });
    has(page.text(), ['Rose shampoo 250 ml is shown at 2.900 KWD', 'What it rests on', 'Rose shampoo 250 ml: 2.900 KWD']);
    await page.click('Set aside');
    assert.deepEqual(sent(page), [], 'nothing goes before the reason is given');
    await page.fill('Reason', 'A sale of the week');
    await page.click('Set aside');
    assert.deepEqual(sent(page), [['POST', '/presence/findings/2/decision', { decision: 'set_aside', because: 'A sale of the week' }]]);
});

test('a channel tells its rhythm, on how many posts a reaction was shown, and what nobody can see', async () => {
    const text = (await open('channels?channel=2')).text();
    has(text, ['1.1', 'The channel shows its last posts only, back to 2027-05-01.', 'How to use it 6', 'Shown on 5 of 6 posts.', 'Shown on none of 6 posts. It is not known.', 'Quay Films', '410', 'Not known without your own statistics: People reached', 'None shown']);
    assert.match(text, /Likes[\s\S]{0,40}Not known/);
});

test('a reaction of a competitor stands beside ours only where the server says that it compares', async () => {
    const answer = changed('presence-channels-one', (channel) => { channel.beside_peers[0].reactions.forEach((one) => { one.compares = false; }); });
    assert.ok(!(await open('channels?channel=2', { answers: { '/presence/channels/2': answer } })).text().includes('410'));
});

test('statistics that were brought keep their origin and their days, and comments are there in sum with how sure that is', async () => {
    const text = (await open('channels?channel=3')).text();
    has(text, ['From: Statistics of the account', 'Brought by Noura Invented', '1,200', 'Columns that were not read: Username', 'Line 4:', '4 comments', 'Rated 2.25 of 5 on average, by 4', 'Displeased 75%', 'delivery 75%, displeased: 3', 'Confidence: low']);
});

test('a page of others leads with what kind of statement it is and what to do, never with an accusation', async () => {
    const list = (await open('reputation')).text();
    has(list, ['Possible issue', 'A price far below ours. Some signs', 'Asks 0.900 KWD', 'Rated 4.5 of 5 by 30 people', 'About delivery: 2 pages on 2 sites', 'About: Rose shampoo 250 ml']);
    const page = await open('reputation?mention=1', { answers: { 'POST /presence/mentions/1/party': fixture('presence-mentions-one'), 'PUT /presence/mentions/1/law-link': fixture('presence-mentions-one') } });
    has(page.text(), ['It asks 0.900 KWD. Our lowest price is 2.500 KWD.', 'What you can do next', 'The compliance center answers this.']);
    await page.click('Note where it was taken up');
    await page.fill('Address of the page in the compliance center', 'https://dash.example.test/legal/risks?risk=4');
    await page.click('Save');
    assert.deepEqual(sent(page), [['PUT', '/presence/mentions/1/law-link', { link: '/legal/risks?risk=4' }]]);
});

test('the score has every part with its weight and what it rests on, and its course breaks where more was known', async () => {
    const page = await open('brand-score');
    has(page.text(), ['84.6', 'It is neither sales nor what people think of us.', 'Can be opened', '20%', 'Something was published in 5 of 7 weeks.', 'Our shop', 'More or less was known from here on', 'Since the time before: +0.5']);
    await page.click('A year');
    assert.equal(page.asked.filter(({ path }) => path.endsWith('/presence/score')).at(-1).query.get('days'), '365');

    const none = changed('presence-score', ({ score }) => { Object.assign(score, { value: null, coverage: '40.00', why_none: { key: 'n', text: 'Only 40% of what counts is known. A score needs 60%.', text_ar: 'لا يكفي.' } }); score.parts[5] = { ...score.parts[5], value: null, contribution: null, missing: { key: 'm', text: 'No confirmed competitor was read.', text_ar: 'لا منافس.' } }; });
    const text = (await open('brand-score', { answers: { '/presence/score': none } })).text();
    has(text, ['Only 40% of what counts is known. A score needs 60%.', 'No confirmed competitor was read.', 'Not known']);
    assert.ok(!text.includes('0 of 100'));
});

test('one brand is asked for with the brand in view, and says that it has no course', async () => {
    const page = await open('brand-score?brand=brand%3A1', { answers: { '/presence/score': changed('presence-score', (data) => { Object.assign(data, { brand: 'brand:1', trend: null, kept_id: null }); }) } });
    assert.equal(page.asked.find(({ path }) => path.endsWith('/presence/score')).query.get('brand'), 'brand:1');
    has(page.text(), ['Digital brand score', 'Rosalie', 'Worked out now for one brand.']);
    assert.ok(!page.text().includes('Over time'));
});

test('advice names its effect as supposed, is taken up by a person, and its draft is written and copied, never published', async () => {
    const page = await open('presence-advice?advice=1', { answers: { 'POST /presence/advice/1/state': fixture('presence-advice-one'), 'POST /presence/advice/1/task': { data: { task_id: 9 } } } });
    has(page.text(), ['Supposed and not measured.', 'Decide which of the two prices is right.', 'Do you know Rose shampoo 250 ml?', 'Put together from the profile, English', 'It stays a draft here', 'With Noura Invented']);
    await page.click('Take it up');
    await page.click('Open a task');
    await page.fill('Who does it', '4');
    await page.click('Open a task');
    assert.deepEqual(sent(page), [['POST', '/presence/advice/1/state', { state: 'taken' }], ['POST', '/presence/advice/1/task', { assigned_to: '4' }]]);
});

test('advice that was proposed again says who had answered it before, and nobody as its decider of today', async () => {
    const text = (await open('presence-advice?advice=1')).text();
    assert.match(text, /Answered before/);
    assert.match(text, /Done by \W*Example Person\W* on .*2027/);
    assert.ok(text.includes('The page was written.') && !text.includes('Proposed by'));
});

test('advice names a person only for a state that person gave it', async () => {
    const as = async (state) => {
        const one = fixture('presence-advice-one');
        one.data = { ...one.data, state, decided_by: 'Noura Invented', decided_at: '2027-06-01T08:00:00Z' };

        return (await open('presence-advice?advice=1', { answers: { '/presence/advice/1': one } })).text();
    };
    has(await as({ value: 'done', label: { text: 'Done', text_ar: 'أُنجزت' } }), ['Done by Noura Invented']);
    assert.ok(!(await as({ value: 'proposed', label: { text: 'Proposed', text_ar: 'مقترحة' } })).includes('Proposed by'));
});

test('no act of these pages publishes, sends, answers, follows or schedules anything outside', () => {
    const buttons = readdirSync(new URL('../../../components/strategy/presence/', import.meta.url)).map((name) => readFileSync(new URL(`../../../components/strategy/presence/${name}`, import.meta.url), 'utf8')).join('\n');
    assert.doesNotMatch(buttons, /center\.(?:post|put|patch)\([^)]*(?:publish|schedule|repl(?:y|ies)|follow|send|contact)/i);
    const acts = ['write', 'edit', 'word', 'copy', 'take', 'doneAct', 'drop', 'give'].map((key) => en.advice[key]).join(' ');
    assert.doesNotMatch(acts, /publish|send|schedule|post/i);
});

test('who may only read is offered nothing to do', async () => {
    const only = { permissions: ['strategy.view'] };
    assert.ok(!(await open('presence/1?finding=2', only)).text().includes('Set aside'));
    assert.ok(!(await open('presence/1', only)).text().includes('Look now'));
    assert.ok(!(await open('channels?channel=2', only)).text().includes('Bring statistics'));
    assert.ok(!(await open('reputation', only)).text().includes('Name a page'));
    const advice = (await open('presence-advice?advice=1', only)).text();
    for (const act of ['Take it up', 'Edit the draft', 'Have it worded', 'Open a task']) assert.ok(!advice.includes(act), act);
});

test('nothing yet and not there are each said in words', async () => {
    const bare = changed('presence', (data) => { Object.assign(data, { sites: [], channels: [] }); });
    assert.match((await open('presence', { answers: { '/presence': bare } })).text(), /The profile names no site and no channel yet[\s\S]*Complete the profile/);
    assert.match((await open('reputation', { answers: { '/presence/mentions': { data: [], meta: { total: 0, page: 1, pages: 1, recurring: [], months: [], called: {} } } } })).text(), /No page of others is known yet\./);
    assert.match((await open('presence/1', { answers: { '/presence/sites/1': () => refused(404, 'not_found', 'Not here') } })).text(), /This is not here/);
    assert.match((await open('channels?channel=2', { answers: { '/presence/channels/2': () => refused(404, 'not_found', 'Not here') } })).text(), /This is not here/);
});

test('in Arabic every page speaks Arabic, without a key of ours and without a loose figure', async () => {
    for (const path of ['presence', 'presence/1', 'presence/1?finding=2', 'channels', 'channels?channel=2', 'channels?channel=3', 'reputation', 'reputation?mention=1', 'brand-score', 'presence-advice', 'presence-advice?advice=1']) {
        const page = await open(path, { locale: 'ar' });
        assert.match(page.text(), /(?:الحضور الرقمي|القنوات|السمعة|درجة العلامة|متجرنا|نصائح)/, path);
        assert.doesNotMatch(page.text(), /strategy[._]presence|undefined|\bnull\b|NaN/, path);
        assert.deepEqual(page.driftingFigures(), [], path);
    }
});

test('what a page does not say is told only of a page that was read, and a hidden figure stays hidden', () => {
    assert.deepEqual(lacksOf(null), []);
    assert.deepEqual(lacksOf({ may_be_listed: true, description: 'x', heading: 'y', names_its_language: true, fits_small_screens: false, images_without_words: 3 }), [{ key: 'phones' }, { key: 'images', n: 3 }]);
    assert.equal(figureOf({ value: null, currency: null }, 'en'), null);
    assert.equal(figureOf({ value: '40', currency: null }, 'en'), '40');
    assert.equal(figureOf({ value: '100', currency: null }, 'en'), '100');
    assert.equal(figureOf({ value: '3.500', currency: 'KWD' }, 'en'), '3.500 KWD');
    assert.deepEqual([lookOf({ state: null }), lookOf({ state: 'unchanged' }), lookOf({ state: 'gone' }), lookOf({ state: 'nothing_public' })].map(({ key }) => key), ['never', 'opened', 'gone', 'closed']);
});

test('days of another method or of other coverage are on no line together', () => {
    const point = (on, value, coverage, version) => ({ on, value, coverage, model_version: version });
    const { listed, line } = stretchesOf([point('a', '80', '85', 1), point('b', '81', '100', 1), point('c', '70', '100', 2), point('d', null, '100', 2), point('e', '72', '100', 2)]);
    assert.deepEqual(listed.map(({ breaks }) => breaks), [null, 'coverage', 'method', null, null]);
    assert.deepEqual(line.map(({ on }) => on), ['c', 'e']);
    assert.deepEqual(stretchesOf([]), { listed: [], line: [] });
});

test('two days on which other parts were known are on no line together, also at the same coverage', () => {
    const point = (on, known) => ({ on, value: '80', coverage: '80', model_version: 1, known });
    const { listed, line } = stretchesOf([point('a', ['sites', 'visibility']), point('b', ['content', 'sites']), point('c', ['sites', 'content'])]);
    assert.deepEqual(listed.map(({ breaks }) => breaks), [null, 'coverage', null]);
    assert.deepEqual(line.map(({ on }) => on), ['b', 'c']);
});

test('an address of the compliance center is kept as its path, and another one goes as it was typed for the server to refuse', () => {
    assert.equal(lawPath('https://dash.example.test/legal/risks?risk=4'), '/legal/risks?risk=4');
    assert.equal(lawPath(' /legal/cases/3 '), '/legal/cases/3');
    assert.equal(lawPath('https://elsewhere.example.test/x'), 'https://elsewhere.example.test/x');
});

test('a channel that was read before and is not now says why not beside what it published, in the list and when it is opened', async () => {
    const shut = { key: 'x', text: 'It did not answer at the last look.', text_ar: 'لم تستجب في آخر محاولة.' };
    const list = changed('presence-channels', (all) => { all.find(({ id }) => id === 2).why_not_read = shut; });
    const one = changed('presence-channels-one', (channel) => { channel.why_not_read = shut; });
    const answers = { '/presence/channels': list, '/presence/channels/2': one };

    for (const path of ['channels', 'channels?channel=2']) has((await open(path, { answers })).text(), ['It did not answer at the last look.', 'a week']);
});

test('a reaction beside that of a competitor says on how many posts each was shown', async () => {
    const text = (await open('channels?channel=2')).text();
    has(text.slice(text.indexOf('Beside')), ['410 (5 of 5)', '210 (5 of 6)']);
});

test('a page whose language is not known does not take that of its neighbours', async () => {
    const text = (await open('presence/1')).text();
    const pages = text.slice(text.indexOf('Its pages'));
    assert.match(pages, /Rules and conditions\s+English/);
    assert.doesNotMatch(pages, /Article\s+English/);
});

test('that nothing waits is said of everything, and not of what a filter or a later page leaves', async () => {
    const settled = changed('presence-mentions', (all) => { for (const one of all) one.state = { value: 'looked_at', label: { key: 'x', text: 'Dealt with', text_ar: 'عولجت' } }; });
    has((await open('reputation', { answers: { '/presence/mentions': settled } })).text(), ['Nothing waits to be looked into.']);
    const some = (await open('reputation?state=looked_at', { answers: { '/presence/mentions': settled } })).text();
    assert.doesNotMatch(some, /Nothing waits to be looked into/);
    has(some, ['None among those listed here.']);

    const done = changed('presence-advice', (all) => { for (const one of all) one.state = { value: 'done', label: { key: 'x', text: 'Done', text_ar: 'تمت' } }; });
    has((await open('presence-advice', { answers: { '/presence/advice': done } })).text(), ['Nothing waits for a decision here.', 'Nobody has taken any of it up yet.']);
    const long = changed('presence-advice', (all, answer) => { all.length = 2; for (const one of all) one.state = { value: 'done', label: { key: 'x', text: 'Done', text_ar: 'تمت' } }; answer.meta = { total: 60, page: 1, pages: 2 }; });
    for (const [path, answer] of [['presence-advice?state=done', done], ['presence-advice', long]]) assert.doesNotMatch((await open(path, { answers: { '/presence/advice': answer } })).text(), /Nothing waits for a decision|Nobody has taken/, path);
});

test('a concern on more than one site is told where no month of the last ones has a page', async () => {
    const old = changed('presence-mentions', (all, answer) => { for (const one of answer.meta.months) Object.assign(one, { pages: 0, to_ask: 0 }); });
    has((await open('reputation', { answers: { '/presence/mentions': old } })).text(), ['Concerns on more than one site', 'About delivery: 2 pages on 2 sites']);
});

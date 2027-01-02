/* The control tower where part of it did not come: the choice of days stays, and what was not asked, not reported or not known is never called calm. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { openPage } from '../../../testing/openPage.mjs';
import { strategyCompanies } from '../../../testing/strategy.mjs';

const read = (name) => JSON.parse(readFileSync(new URL(`../../../../../../tools/screens/fixtures/strategy/${name}.json`, import.meta.url)));
const AT = '/strategy/companies/7';
const broken = () => new Response(JSON.stringify({ message: 'Broken.' }), { status: 500, headers: { 'Content-Type': 'application/json' } });

const open = (address, answers = {}) => openPage(address, {
    companies: [{ id: 1, name: 'First Trading' }, { id: 2, name: 'Second Trading' }], selected: [1],
    answers: {
        ...Object.fromEntries([['strategic-health', 'strategic-health'], ['guard', 'guard'], ['opportunities/board', 'opportunities-board'], ['objectives', 'objectives'], ['decisions', 'decisions']].map(([part, name]) => [`${AT}/${part}`, read(name)])),
        '/strategy/center/companies': strategyCompanies(), [`${AT}/choices`]: { data: {} }, [`${AT}/office/tower`]: read('office-tower'),
        '/strategy/group/office/tower': read('group-office-tower'), '/ai/status': { data: { ready: true } }, '/ai/capabilities': { data: {} }, ...answers,
    },
});
const tower = (change) => { const answer = read('office-tower'); change(answer.data); return { [`${AT}/office/tower`]: answer }; };
const group = (change) => { const answer = read('group-office-tower'); change(answer); return { '/strategy/group/office/tower': answer }; };
const said = async (address, answers) => { const view = await open(address, answers); const text = view.text(); view.close(); return text; };

test('a tower that fails keeps the choice of its days, and other days are asked for', async () => {
    const view = await open('/strategy?entity=7', { [`${AT}/office/tower`]: broken });
    await view.click('7 days');
    assert.equal(view.asked.filter(({ path }) => path === `${AT}/office/tower`).at(-1).query.get('days'), '7');
    view.close();

    const whole = await said('/strategy?entity=7');
    assert.equal(whole.match(/90 days/g).length, 1, 'and it stands once where the tower came');
});

test('a question nothing was reported to is named, and that is no good news', async () => {
    const asked = /What happens outside[^?]*\?\s*Nothing was reported here\. That does not mean that nothing is there\./;

    assert.match(await said('/strategy?entity=7', tower((data) => { data.questions.find(({ key }) => key === 'outside').cards = []; })), asked);
    assert.doesNotMatch(await said('/strategy?entity=7'), /Nothing was reported here/);
});

test('that nothing calls for action is not said without how many are not known', async () => {
    const alone = tower((data) => data.questions.forEach(({ cards }) => cards.forEach((card) => { card.state = 'unknown'; })));

    assert.match(await said('/strategy?entity=7', alone), /0.? of .?14.? call for action, .?0.? for watching\. Not known: .?14/);
});

test('a brief that brought no line is named with its day', async () => {
    assert.match(await said('/strategy?entity=7', tower((data) => { data.lines = []; })), /As told in the daily brief of Dec 20, 2026\.\s*There is no line to show yet/);
});

test('a score that is not known says why', async () => {
    const health = read('strategic-health');
    health.data.score.why_none = { key: 'x', text: 'Too little of it is known.', text_ar: 'المعروف منه قليل.' };

    assert.match(await said('/strategy?entity=7', { [`${AT}/strategic-health`]: health }), /Too little of it is known\./);
});

test('how grave the matter of a decision is stands beside its state in a word', async () => {
    const decisions = read('decisions');
    decisions.data[0].severity = 'critical';

    assert.match(await said('/strategy?entity=7', { [`${AT}/decisions`]: decisions }), new RegExp(`${decisions.data[0].state_name.text}, Critical`));
});

test('what may wait without anybody knowing has no tick before it', async () => {
    const ticks = async (waiting) => {
        const view = await open('/strategy?entity=7', tower((data) => { data.waiting = { first: [], count: 0, has_more: false, parts_that_could_not_say: 0, ...waiting }; }));
        const line = view.all('p').find((one) => /needs__nothing|calm/.test(String(one.props.class)) && /waits/.test(one.text()));
        const drawn = JSON.stringify(line.all('path').map(({ props }) => props.d));
        view.close();

        return drawn;
    };
    const done = await ticks({});

    assert.notEqual(await ticks({ parts_that_could_not_say: 2 }), done);
    assert.notEqual(await ticks({ has_more: true }), done);
});

test('beside each other every matter says in a word how it stands, and not by its colour alone', async () => {
    const view = await open('/strategy?entities=7,8', group((answer) => { answer.data.companies[1].cards.find(({ key }) => key === 'know.profile').state = 'good'; }));
    const words = view.all('span').filter(({ props }) => String(props.class ?? '').includes('cell__stands')).map((one) => one.text());

    for (const word of ['Act', 'Watch', 'Well', 'Not known']) assert.ok(words.includes(word), word);
    view.close();
});

test('matters stand alike in every company only where every company answered and all of them are here', async () => {
    const third = (answer, state) => answer.data.companies.push({ company: { id: 10, name: 'Third House', name_ar: 'البيت الثالث', country: 'KW' }, state, failed: 0, made_at: null, cards: [] });

    assert.match(await said('/strategy?entities=7,8'), /Stands the same in every company(?! that)/);
    assert.match(await said('/strategy?entities=7,8', group((answer) => { answer.meta = { ...answer.meta, total: 9, last_page: 2 }; })), /Stands the same in every company that answered here/);

    const failed = await said('/strategy?entities=7,8', group((answer) => third(answer, 'failed')));
    assert.match(failed, /Stands the same in every company that answered here/);
    assert.ok(failed.match(/This company could not be asked\./g).length > 1, 'and at each matter it says that it was not asked');

    const one = await said('/strategy?entities=7,8', group((answer) => { Object.assign(answer.data.companies[1], { state: 'failed', cards: [] }); }));
    assert.doesNotMatch(one, /Stands the same/, 'one company that answered stands like nobody');
});

test('a piece under the towers that did not come is named and asked for again, and one that came is not', async () => {
    const view = await open('/strategy?entity=7', { [`${AT}/guard`]: broken, [`${AT}/decisions`]: broken });
    assert.match(view.text(), /These did not come: Open cases, Decisions\./);
    const before = view.asked.filter(({ path }) => path === `${AT}/guard`).length;
    await view.click('Try again');
    assert.equal(view.asked.filter(({ path }) => path === `${AT}/guard`).length, before + 1);
    assert.equal(view.asked.filter(({ path }) => path === `${AT}/strategic-health`).length, 1, 'what came is not asked again');
    view.close();
    assert.doesNotMatch(await said('/strategy?entity=7'), /These did not come/);
});

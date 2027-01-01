/* The office, its work, its results and its projects in the states no walk meets: an answer that waits, a plan without a part, a half that fails, what is closed. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { holderOf, workforceOffices } from '../../testing/workforce.mjs';
import { asks, playbooks, project, projectLine, projects, versionOf } from '../../testing/workforceChief.mjs';
import { costOf } from '../../testing/workforceCost.mjs';
import { now, OFFICE_PAGES } from '../../testing/workforceOffice.mjs';
import { day, OPS_PAGES } from '../../testing/workforceOps.mjs';
import { feedback } from '../../testing/workforceAcademy.mjs';
import { messages } from '../../testing/workforceTalk.mjs';
import { board, orderIn, question, result, resultLine, results, run, runs, working } from '../../testing/workforceWork.mjs';

const O = '/workforce/offices/21';
const PAGES = [...new Set([...OFFICE_PAGES, ...OPS_PAGES, 'workforce.rooms', 'workforce.meetings', 'workforce.ask', 'workforce.projects', 'workforce.projects.item', 'workforce.work', 'workforce.work.item', 'workforce.mine', 'workforce.results', 'workforce.results.item', 'workforce.staff.item'])];
const said = (en) => ({ key: 'x', text: en, text_ar: en });
async function open(path, answers, offices = workforceOffices()) {
    const page = await openPage(path, { locale: 'en', answers: { '/auth/me': holderOf(PAGES, { locale: 'en' }), '/workforce/center/offices': offices, [`${O}/academy/feedback`]: feedback([]), [`${O}/messages`]: messages([]), ...answers } });
    return { page, read: () => page.text().replace(/[\u2060\u2066-\u2069]/g, '').replace(/\s+/g, ' ') };
}
const order = (one, rows, withheld = 0) => ({ [`${O}/orders/4`]: one, [`${O}/orders/4/runs`]: runs(), [`${O}/orders/4/runs/31`]: { data: run() }, [`${O}/results`]: results(rows, withheld), [`${O}/costs/of/order/4`]: costOf(), [`${O}/orders/4/quality`]: () => new Response('{}', { status: 404 }) });
const ofProject = (answer, more = {}) => ({ [`${O}/projects/4`]: answer, [`${O}/costs/of/project/4`]: costOf(), ...more });
const withResult = (more) => ofProject(project('to_decide', { result: resultLine(9, 'passed') }), { [`${O}/results/9`]: result('passed', more) });

test('work that waits for an answer still says what was asked of it, what is expected and what came of it before', async () => {
    const { page, read } = await open('/workforce/work/4', order(question(), [resultLine(9, 'superseded')]));
    assert.match(read(), /معرفة سبب انخفاض هامش الربح/);
    assert.match(read(), /جواب في أسطر/);
    assert.match(read(), /The margin fell by 2\.4%/);
    page.close();
});

test('where every result of a piece of work is closed to the reader, nobody says that nothing came of it', async () => {
    const closed = await open('/workforce/work/4', order(orderIn('completed'), [], 2));
    assert.match(closed.read(), /2 results rest on something you do not have access to/);
    assert.doesNotMatch(closed.read(), /Nothing came of it yet/);
    closed.page.close();
    const none = await open('/workforce/work/4', order(orderIn('running'), []));
    assert.match(none.read(), /Nothing came of it yet/);
    none.page.close();
});

test('of work that stands still and is more than is shown, the page says how many more there are and leads to them', async () => {
    const still = Array.from({ length: 5 }, () => working());
    const { page, read } = await open('/workforce/work', { [`${O}/tasks/board`]: board({ yours: { stands_still: still } }) });
    assert.match(read(), /2 more/);
    assert.ok(page.all('a').some(({ props }) => JSON.stringify([props.to, props.href]).includes('stands_still')));
    page.close();
});

test('a notice worth a look is said on the line that closes the notices, whatever stands before it', async () => {
    const words = (key, severity, en) => ({ key, part: 'a', severity, words: { en, ar: en } });
    const { page } = await open('/workforce/results/9', { [`${O}/results/9`]: result('passed', { findings: [words('a', 'informational', 'Ten shops were read.'), words('b', 'notable', 'One shop sent nothing.')] }), [`${O}/orders/4/quality`]: () => new Response('{}', { status: 404 }) });
    const line = page.all('summary').map((one) => one.text()).find((text) => /What stands out/.test(text)) ?? page.all('button').map((one) => one.text()).find((text) => /What stands out/.test(text));
    assert.match(line, /Worth a look: .*One shop sent nothing/);
    page.close();
});

test('whoever opens the notices of a result or of a project reads all of them, the note on its categories too', async () => {
    const notices = [...Array.from({ length: 7 }, (_, n) => ({ key: 'note', part: 'a', severity: 'informational', words: said(`Notice ${n + 1} of the report.`) })), { key: 'method', part: 'a', severity: 'informational', words: said('Categories are a grouping of this platform.') }].map((one) => ({ ...one, words: { en: one.words.text, ar: one.words.text } }));
    for (const [path, answers] of [['/workforce/results/9', { [`${O}/results/9`]: result('passed', { findings: notices }), [`${O}/orders/4/quality`]: () => new Response('{}', { status: 404 }) }], ['/workforce/projects/4', withResult({ findings: notices })]]) {
        const { page, read } = await open(path, answers);
        for (const line of [/Notice 1 of the report/, /Notice 7 of the report/, /Categories are a grouping of this platform/]) assert.match(read(), line, path);
        page.close();
    }
});

test('the result of a project says what is urgent, where answers differ and what is not known before anything is opened', async () => {
    const { page, read } = await open('/workforce/projects/4', withResult({ why: said('It was made again.'), is_of_a_former_aim: true }));
    const before = read().split('What stands behind the result')[0];
    for (const line of [/Costs rose in November/, /Two answers name another margin/, /Delivery cost/, /No cost is recorded/, /It was made again/, /earlier aim/i]) assert.match(before, line);
    assert.match(read(), /The rate of today was used for all months/, 'what it takes for given stands behind it');
    page.close();
});

test('a plan that cannot begin and has no part keeps where the project stands, what may be done, its question and who leads it', async () => {
    const proposed = versionOf(1, 'asks', { can_begin: false, steps: [], missing: [], question: asks().question, problems: [said('The plan is not whole.')] });
    const { page, read } = await open('/workforce/projects/4', ofProject(project('planning', { proposed, may: ['cancel', 'change'] })));
    for (const line of [/Being planned|planned/i, /The plan is not whole/, /Which countries are meant/, /Nour/]) assert.match(read(), line);
    assert.ok(page.all('button').some((one) => /call.*off|cancel/i.test(one.text())), page.all('button').map((one) => one.text()).join('|'));
    page.close();
});

test('a project nobody answers for says so, among those on their way and among those that are over', async () => {
    for (const [query, state] of [['', 'running'], ['?state=over', 'completed']]) {
        const { page, read } = await open(`/workforce/projects${query}`, { [`${O}/projects`]: projects([projectLine(4, state, { responsible: null })], { counts: { [state]: 1 } }) });
        assert.match(read(), /Nobody is named/);
        page.close();
    }
});

test('a request that cannot be planned says why beside its question', async () => {
    const { page, read } = await open('/workforce/ask', { [`${O}/playbooks`]: playbooks(), [`${O}/whom`]: { data: [] }, [`POST ${O}/ask`]: { data: { ...asks(), problems: [said('That company is not of this office.')] } } });
    await page.fill('What do you need?', 'Assess a market');
    await page.fire(page.all('form')[0], 'submit');
    assert.match(read(), /That company is not of this office/);
    assert.match(read(), /Which countries are meant/);
    page.close();
});

test('a house nobody works in leads to its rooms in the management view as well', async () => {
    const empty = now({ layout: null, figures: [], gatherings: [], why: 'house_is_being_built' });
    empty.data.office.may = ['arrange', 'meet'];
    const { page } = await open('/workforce/office?office=21&view=management', { [`${O}/now`]: empty, '/workforce/mine/houses': { data: [] } });
    const led = page.all('nav').filter(({ props }) => props.class === 'hq__links').flatMap((nav) => nav.all('a')).map(({ props }) => props.href);
    assert.deepEqual(led, ['/workforce/rooms', '/workforce/meetings']);
    page.close();
});

test('a day on which nothing was done says why nothing is planned after it', async () => {
    const bare = day();
    Object.assign(bare.data, { finished: [], failed: [], open: [], tomorrow: null, why_no_tomorrow: { en: 'The clock of this office is stopped.', ar: 'الساعة متوقفة.' } });
    Object.keys(bare.data.counts).forEach((key) => { bare.data.counts[key] = 0; });
    const { page, read } = await open('/workforce/day', { [`${O}/day`]: bare });
    assert.match(read(), /The clock of this office is stopped/);
    page.close();
});

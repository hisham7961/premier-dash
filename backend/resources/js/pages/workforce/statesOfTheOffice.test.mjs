/* What an office says in the states no walk meets: a half that does not answer, more than one page holds, something under way, a right that is missing. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { costAnswers, entries, load, nothingYet, overview } from '../../testing/workforceCost.mjs';
import { holderOf, workforceOffices } from '../../testing/workforce.mjs';
import { GOV_PAGES, approvals, emergency, govAnswers, holdOf } from '../../testing/workforceGov.mjs';
import { TALK_PAGES, request, talkAnswers, thread } from '../../testing/workforceTalk.mjs';

const wrong = () => { throw new Error('this does not answer'); };
const at = (pages, answers) => (path, over = {}) => openPage(path, { answers: { '/auth/me': holderOf([...pages, 'legal.approvals']), '/workforce/center/offices': workforceOffices(), ...answers(over) } });
const gov = at(GOV_PAGES, govAnswers);
const talk = at(TALK_PAGES, talkAnswers);
const cost = (path, over = {}) => openPage(path, { answers: costAnswers(21, over) });
const words = (page) => page.text().replace(/[\u2066-\u2069]/g, '');

test('messages that do not come leave their boxes and kinds, and the one that is open by its address is still read', async () => {
    const list = await talk('/workforce/messages?box=unread', { '/messages': wrong });
    const of = words(list);
    list.close();
    for (const said of [/Mentions|mention/i, /Sent/, /Any kind|Kind/i, /Try again|Retry/i]) assert.match(of, said);

    const page = await talk('/workforce/messages/51', { '/messages': wrong, '/messages/51': thread([request({ id: 51, words: 'What do the gloves cost us' })]) });
    const text = words(page);
    page.close();
    assert.match(text, /What do the gloves cost us/);
    assert.match(text, /Try again|Retry/i);
});

test('those that wait behind the first say until when they can be decided, and none of them is without a way', async () => {
    const [one] = approvals()({ query: new URLSearchParams('for=me') }).data;
    const some = Array.from({ length: 3 }, (_, n) => ({ ...one, id: 700 + n, title: `Request ${n + 1}`, title_ar: `طلب ${n + 1}`, expires_at: '2027-03-20T09:00:00Z', ...(n === 1 ? { answered_here: false, of: 'strategy', to: null } : {}) }));
    const page = await gov('/workforce/approvals', { '/approvals': approvals(some) });
    const text = words(page).split('Request 2')[1];
    const ways = page.all('a').map((link) => String(link.props.href ?? link.props.to));
    page.close();
    assert.match(text.split('Request 3')[0], /Can be decided until|until Mar|Until/i);
    assert.ok(ways.some((way) => way.includes('/workforce/approvals/701')), 'one of another center without a page of its own is read here');
});

test('more that wait than were fetched are told under the rest as well, and the rest is not counted as all', async () => {
    const [one] = approvals()({ query: new URLSearchParams('for=me') }).data;
    const some = Array.from({ length: 9 }, (_, n) => ({ ...one, id: 700 + n, title: `Request ${n + 1}`, title_ar: `طلب ${n + 1}` }));
    const of = approvals(some);
    const page = await gov('/workforce/approvals', { '/approvals': (asked) => { const its = of(asked); return { ...its, meta: { ...its.meta, total: 120 } }; } });
    const text = words(page);
    page.close();
    assert.match(text, /The rest of what waits for you\s*115/);
    assert.match(text.split('Request 9')[1], /111 more wait for you/);
});

test('a request says that a person asked for it, and not only a name', async () => {
    const page = await gov('/workforce/approvals/7');
    const text = words(page);
    page.close();
    assert.match(text, /Asked by|Who asks/i);
});

test('what still runs and what is still held is told openly while a stop comes to rest', async () => {
    const page = await gov('/workforce/emergency', { '/emergency': emergency({ standing: [holdOf(5, 'department', 'stopping')] }) });
    const folded = page.all('details').map((one) => one.text()).join(' ');
    const text = words(page);
    page.close();
    assert.match(text, /2 pieces of work have not ended their step yet/);
    assert.doesNotMatch(folded, /have not ended their step yet/);
});

test('where the names of what can be put to rest do not come, that is said with the way to ask again', async () => {
    const page = await gov('/workforce/emergency', { '/emergency/targets': wrong });
    const text = words(page);
    page.close();
    assert.match(text, /Try again|Retry/i);
});

test('the calls of a month keep what narrows them when they do not come, and days of one page do not pass for the month', async () => {
    const lost = await cost('/workforce/costs/lines?office=21', { '/costs/entries': wrong });
    const without = words(lost);
    lost.close();
    assert.match(without, /Kind of amount/);
    assert.match(without, /Try again|Retry/i);

    const all = entries();
    const many = await cost('/workforce/costs/lines?office=21', { '/costs/entries': { ...all, meta: { ...all.meta, total: 300, last_page: 12 } } });
    const text = words(many);
    many.close();
    assert.match(text, /the calls of this page alone, \d+ of 300/);
});

test('what the month took stands where the rows of it do not answer', async () => {
    const page = await cost('/workforce/costs?office=21', { '/costs/by/department': wrong });
    const text = words(page);
    page.close();
    assert.match(text, /Tokens/);
});

test('work that is left out of the count is told where nothing is counted', async () => {
    const empty = await cost('/workforce/costs/load?office=21', { '/costs/load': load({ open: 0, by_stage: {}, waiting: 0, waiting_since: null, overdue: 0, employees: [], next: [], waits_for_a_budget: [], waits_for_a_budget_in_all: 0, may_be_more: true }) });
    const none = words(empty);
    empty.close();
    assert.match(none, /need a permission you do not hold are not counted here/);

    const first = await cost('/workforce/costs?office=21', { '/costs': { data: { ...nothingYet().data, may_be_more: true } } });
    const begins = words(first);
    first.close();
    assert.match(begins, /need a permission you do not hold are not counted here/);
});

test('the next tasks of a stage are counted as the office has them, and not as the ten that are shown', async () => {
    const some = load();
    const [one] = some.data.next;
    const page = await cost('/workforce/costs/load?office=21', { '/costs/load': load({ waiting: 40, by_stage: { ...some.data.by_stage, [one.stage]: 37 } }) });
    const heads = page.all('h3').map((piece) => piece.text()).join(' ');
    page.close();
    assert.match(heads, /\b37\b/);
});

test('a limit that is near its end says so in words where it stands alone', async () => {
    const page = await cost('/workforce/costs?office=21', { '/costs': overview({ waits_for_a_budget: [], waits_for_a_budget_in_all: 0, limits: overview().data.limits.filter(({ state }) => state === 'near') }) });
    const text = words(page);
    page.close();
    assert.match(text.split('Nearest its end')[1].slice(0, 260), /More than four fifths are used/);
});

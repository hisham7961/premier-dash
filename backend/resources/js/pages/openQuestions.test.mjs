/* Whoever leaves before the first answer finds the question where it was, and goes on in the one conversation. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { openPage } from '../testing/openPage.mjs';
import { strategyCompanies } from '../testing/strategy.mjs';

const read = (name) => JSON.parse(readFileSync(new URL(`../../../../tools/screens/fixtures/strategy/${name}.json`, import.meta.url)));
const companies = [{ id: 1, name: 'First Trading' }, { id: 2, name: 'Second Trading' }];
const AT = '/strategy/companies/7/office';
const MEETING = '/strategy/office?entity=7';
const ASK = 'POST /ai/conversations/ask';
const turn = (id, role, content) => ({ id, role, state: 'answered', content, blocks: role === 'assistant' ? [{ type: 'paragraph', text: content }] : [], sources: [] });
const answered = (question, { id = 77, joined = false } = {}) => ({ data: { conversation: { id, message_count: 2 }, joined, question: turn(id * 10, 'user', question), message: turn(id * 10 + 1, 'assistant', `Answer to ${question}`) } });
const refused = (status, body) => new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
const bodies = (view) => view.asked.filter(({ path, method }) => method === 'POST' && path === '/ai/conversations/ask').map(({ body }) => body);
const submit = async (view) => view.fire(view.all('form').find((form) => form.text().includes('Ask')), 'submit');
const times = (view, words) => view.text().split(words).length - 1;

const open = (address, answers) => openPage(address, {
    companies, selected: [1],
    answers: {
        '/strategy/center/companies': strategyCompanies(), '/strategy/companies/7/choices': { data: {} }, [`${AT}/today`]: read('office-today'), [`${AT}/briefs`]: read('office-briefs'),
        [`${AT}/settings`]: read('office-settings'), [`${AT}/people`]: read('office-people'), [`${AT}/sent`]: read('office-sent'), [`${AT}/meetings`]: read('office-meetings'), [`${AT}/meetings/3`]: read('office-meetings-one'),
        [`PUT ${AT}/meetings/3/conversation`]: { data: {} }, '/ai/status': { data: { ready: true } }, '/ai/capabilities': { data: {} },
        '/ai/conversations': { data: [], meta: { kept_days: null } }, ...answers,
    },
    otherwise: { data: [] },
});

test('a question left in the meeting stands there again, and the next one goes into its conversation', async () => {
    let meanwhile = '';
    const view = await open(MEETING, {
        async [ASK]() {
            if (bodies(view).length > 1) return answered('And then?');
            await view.leave('/assistant');
            await view.leave(MEETING);
            meanwhile = view.text();

            return answered('Why the shop?');
        },
    });
    await view.fill('Ask about this brief', 'Why the shop?');
    await submit(view);

    assert.match(meanwhile, /Why the shop\?/);
    assert.equal(times(view, 'Answer to Why the shop?'), 1);
    assert.deepEqual(view.asked.filter(({ method }) => method === 'PUT').map(({ body }) => body), [{ conversation_id: 77 }]);

    await view.fill('Ask about this brief', 'And then?');
    await submit(view);
    assert.equal(bodies(view).length, 2, 'nothing was asked twice');
    assert.equal(bodies(view)[1].conversation_id, 77);
    view.close();
});

test('an answer that came while nobody was there is shown to whoever comes back, and in no other place', async () => {
    const view = await open('/assistant', {
        async [ASK]() {
            if (bodies(view).length > 1) return answered('And in May?');
            await view.leave(MEETING);

            return answered('What was revenue?');
        },
    });
    await view.fill('Your question', 'What was revenue?');
    await submit(view);
    assert.doesNotMatch(view.text(), /What was revenue\?/);

    await view.leave('/assistant');
    await view.settle();
    assert.equal(times(view, 'Answer to What was revenue?'), 1);
    await view.fill('Your question', 'And in May?');
    await submit(view);
    assert.equal(bodies(view)[1].conversation_id, 77);
    view.close();
});

test('one that failed while nobody was there gives the words back, and one that has to wait is put again', async () => {
    const view = await open('/assistant', {
        async [ASK]() {
            const many = bodies(view).length;
            if (many === 1) {
                await view.leave(MEETING);

                return refused(503, { message: 'Not now.' });
            }

            return many === 2 ? refused(409, { message: 'Still answering.', problems: ['still_answering'] }) : answered('What was revenue?');
        },
    });
    await view.fill('Your question', 'What was revenue?');
    await submit(view);
    await view.leave('/assistant');
    await view.settle();

    // The words are in the box again: pressing Ask is enough.
    await submit(view);
    assert.deepEqual(bodies(view).map(({ question }) => question), Array(3).fill('What was revenue?'));
    assert.equal(times(view, 'Answer to What was revenue?'), 1);
    view.close();
});

test('another conversation begun on purpose says so, and one joined on the server is opened whole', async () => {
    const view = await open('/assistant', {
        async [ASK]() {
            if (bodies(view).length === 1) {
                await new Promise((resolve) => setTimeout(resolve, 20));
                view.fire(view.all('button').find((one) => one.text().trim() === 'New'), 'click');
                await new Promise((resolve) => setTimeout(resolve, 20));

                return answered('What was revenue?');
            }

            return answered('And in May?', { id: 78, joined: true });
        },
        '/ai/conversations/78': { data: { id: 78, messages: [turn(1, 'user', 'Asked on the phone'), turn(2, 'assistant', 'Said there'), turn(3, 'user', 'And in May?'), turn(4, 'assistant', 'Said here')], attachments: [] }, meta: { withheld: 0 } },
    });
    await view.fill('Your question', 'What was revenue?');
    await submit(view);
    assert.doesNotMatch(view.text(), /Answer to What was revenue\?/);

    await view.fill('Your question', 'And in May?');
    await submit(view);
    assert.deepEqual(bodies(view).map(({ apart }) => apart), [undefined, true]);
    for (const said of [/Asked on the phone/, /Said here/]) assert.match(view.text(), said);
    view.close();
});

test('a question that was told to wait names the conversation it waited for, by itself and when it is asked again', async () => {
    const view = await open('/assistant', {
        [ASK]: () => (bodies(view).length < 7 ? refused(409, { problems: ['still_answering'], conversation_id: 78 }) : answered('What was revenue?', { id: 78, joined: true })),
        '/ai/conversations/78': { data: { id: 78, messages: [turn(1, 'user', 'Asked at the desk'), turn(2, 'assistant', 'Said there')] } },
    });
    await view.fill('Your question', 'What was revenue?');
    await submit(view);
    assert.equal(bodies(view).length, 6);
    assert.equal(bodies(view)[0].conversation_id, undefined);

    // The words are in the box again. Whoever sends them goes on where they waited.
    await submit(view);
    assert.deepEqual(bodies(view).slice(1).map((body) => [body.conversation_id, body.waited]), Array(6).fill([78, true]));
    assert.match(view.text(), /Said there/);
    view.close();
});

test('whoever begins another conversation after being told to wait does not go on in the first', async () => {
    const view = await open('/assistant', { [ASK]: () => (bodies(view).length < 7 ? refused(409, { problems: ['still_answering'], conversation_id: 78 }) : answered('Something else?', { id: 79 })) });
    await view.fill('Your question', 'What was revenue?');
    await submit(view);
    await view.click('New');
    await view.fill('Your question', 'Something else?');
    await submit(view);
    assert.deepEqual([bodies(view)[6].conversation_id, bodies(view)[6].apart], [undefined, true]);
    view.close();
});

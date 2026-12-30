/* The work of an office: the board and the list, one piece of it in its states, giving it, and what came of it. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../../testing/openPage.mjs';
import { workQuality } from '../../../testing/workforceQuality.mjs';
import { feedback } from '../../../testing/workforceAcademy.mjs';
import { holderOf, workforceOffices } from '../../../testing/workforce.mjs';
import { costOf } from '../../../testing/workforceCost.mjs';
import { RANA, asking, board, lineOf, methods, orderIn, question, result, resultLine, results, run, runs, tasks, whom, working } from '../../../testing/workforceWork.mjs';

const HERE = '/workforce/offices/21';
const PAGES = ['workforce.work', 'workforce.work.item', 'workforce.results', 'workforce.results.item', 'legal.status', 'legal.duty'];
const leads = (page, to) => page.all('a').some((link) => [link.props.href, link.props.to].includes(to));
const choices = { data: { department: [{ value: 3, name: 'Finance', name_ar: 'المالية' }] } };
const refused = (status, message = 'Not here.') => () => new Response(JSON.stringify({ message, details: [{ en: message, ar: message }] }), { status });
const giving = { [`${HERE}/whom`]: whom(), [`${HERE}/choices`]: choices, [`${HERE}/methods`]: methods() };
const open = (path, answers, { locale = 'en', offices = workforceOffices(), ...held } = {}) => openPage(path, {
    locale, answers: { '/auth/me': holderOf(PAGES, { locale, ...held }), '/workforce/center/offices': offices, [`${HERE}/academy/feedback`]: feedback([]), ...answers },
});
// The address is the server's: an open page stands for that of the approval and of the review.
const one = (order, more = {}) => ({
    [`${HERE}/orders/4`]: order, [`${HERE}/orders/4/runs`]: runs(), [`${HERE}/orders/4/runs/31`]: { data: run() }, [`${HERE}/results`]: results([]), [`${HERE}/costs/of/order/4`]: costOf(), [`${HERE}/orders/4/quality`]: workQuality(), [`${HERE}/messages`]: { data: [], meta: { total: 0, may: [] } }, ...more,
});
const sent = (page) => page.asked.filter(({ method, path }) => method !== 'GET' && path.startsWith('/workforce/')).map(({ method, path, body }) => [method, path.replace(HERE, ''), body]);
const askedOf = (page, path) => page.asked.filter((it) => it.path === HERE + path).map(({ query }) => Object.fromEntries(query));
const read = (page) => page.text().replace(/\s+/g, ' ');
const told = (page) => page.all('button').map((piece) => piece.text());

test('the board says how much stands where and what waits for the reader, then what is held up and why, what goes on and what comes', async () => {
    const page = await open('/workforce/work', { [`${HERE}/tasks/board`]: board() });
    const text = read(page);
    for (const said of [/Waits for you.*1 Asks you a question.*أرقام الربع الأخير.*Answer/, /1 Now.*تكلفة التوصيل.*2 of 6/, /11 Held up.*Held up.*All 11/, /Legal center/, /بانتظار الوزارة/, /2 Next.*Next.*قراءة سوق جدة.*Strategic center/, /Work about a record that is not open to you/, /0 Done Nothing was finished yet/]) assert.match(text, said);
    assert.equal(leads(page, '/legal/status/4'), true, 'work of the law leads to its own page');
    page.close();
});

test('an office without work offers to give some to whoever may, and says that nothing waits', async () => {
    const empty = board({ yours: {}, parts: { now: [], held_up: [], next: [], done: [] } });
    const page = await open('/workforce/work', { [`${HERE}/tasks/board`]: empty });
    assert.match(read(page), /Nothing waits for you here.*Work given to an employee/);
    assert.equal(told(page).filter((label) => label === 'Give work').length, 2);
    page.close();

    const reader = await open('/workforce/work', { [`${HERE}/tasks/board`]: { ...empty, meta: { ...empty.meta, may: [] } } }, { permissions: ['workforce.view'] });
    assert.equal(told(reader).includes('Give work'), false);
    reader.close();
});

test('the list asks for what is not finished until more is chosen, and keeps what was chosen in its address', async () => {
    const page = await open('/workforce/work?as=list', { [`${HERE}/tasks`]: tasks() });
    assert.match(read(page), /تكلفة التوصيل.*رخصة المخزن.*قراءة سوق جدة/);
    assert.equal(askedOf(page, '/tasks').at(-1).part, 'open');
    assert.equal(askedOf(page, '/tasks/board').length, 0, 'only what is shown is asked for');
    await page.fill('How it stands', 'held_up');
    assert.equal(askedOf(page, '/tasks').at(-1).part, 'held_up');
    page.close();

    const none = await open('/workforce/work?as=list&from=law', { [`${HERE}/tasks`]: tasks([]) });
    assert.match(read(none), /No work fits what is chosen here/);
    assert.equal(askedOf(none, '/tasks').at(-1).from, 'law');
    await none.click('Show all work');
    assert.equal(askedOf(none, '/tasks').at(-1).from, undefined);
    none.close();
});

test('giving work shows what its kind needs before it is sent, and sends nothing while that is missing', async () => {
    let given = null;
    const page = await open('/workforce/work?to=d12', { [`${HERE}/tasks/board`]: board(), ...giving, [`POST ${HERE}/orders`]: () => { given = orderIn('queued'); return given; }, ...one(orderIn('queued')) });
    assert.match(read(page), /Give work to Nour/);
    assert.equal(askedOf(page, '/methods').at(-1).to, 'd12');
    await page.fill('What is to be done', 'معرفة سبب انخفاض هامش الربح');
    await page.fill('Kind of work', 'margins');
    assert.match(read(page), /Says why a margin changed.*Market.*How deep/);
    await page.click('Give it');
    assert.match(read(page), /Market/);
    assert.deepEqual(sent(page), [], 'nothing goes while a needed field is empty');
    await page.fill('Market', 'الكويت');
    await page.click('Give it');
    const [[method, path, body]] = sent(page);
    assert.deepEqual([method, path], ['POST', '/orders']);
    assert.deepEqual([body.to, body.purpose, body.input.method, body.input.skill.market ?? body.input.skill], ['d12', 'معرفة سبب انخفاض هامش الربح', 'margins', 'الكويت']);
    assert.match(body.key, /^web-/);
    assert.notEqual(given, null);
    page.close();
});

test('a kind that is not ready says why, somebody who cannot have work now is not taken over in silence, and nobody can be chosen yet', async () => {
    const page = await open('/workforce/work?to=d13', { [`${HERE}/tasks/board`]: board(), ...giving });
    assert.match(read(page), /Choose who does it.*It is paused/);
    await page.click('Decide later');
    assert.match(read(page), /Nobody has it yet.*Department/);
    await page.fill('Kind of work', 'cash');
    assert.match(read(page), /No bank account is connected/);
    page.close();
});

test('work that waits for an answer shows the question and takes the answer on its own page', async () => {
    const page = await open('/workforce/work/4', { ...one(question()), [`POST ${HERE}/orders/4/answer`]: orderIn('running') });
    assert.match(read(page), /It waits for an answer.*أي شركة تقصد؟/);
    await page.fire(page.all('form').at(-1), 'submit');
    assert.match(read(page), /Write an answer first/);
    await page.fill('Your answer', 'روزالي');
    await page.fire(page.all('form').at(-1), 'submit');
    assert.deepEqual(sent(page), [['POST', '/orders/4/answer', { seen: 3, answer: 'روزالي' }]]);
    page.close();
});

test('a question that asks for fields is answered field by field', async () => {
    const asks = { fields: [{ name: 'market', label: { en: 'Market', ar: 'السوق' }, type: 'text', is_needed: true }] };
    const page = await open('/workforce/work/4', { ...one(question(), { [`${HERE}/orders/4/runs`]: runs(undefined, asks) }), [`POST ${HERE}/orders/4/details`]: orderIn('running') });
    await page.fill('Market', 'الكويت');
    await page.fire(page.all('form').at(-1), 'submit');
    assert.deepEqual(sent(page), [['POST', '/orders/4/details', { seen: 3, answers: { market: 'الكويت' } }]]);
    page.close();
});

test('whoever may not answer sees the question and no box, and only what they may do is offered', async () => {
    const page = await open('/workforce/work/4', one(question({ may: [] })));
    assert.match(read(page), /أي شركة تقصد؟/);
    assert.match(read(page), /Somebody who may answer is asked/);
    assert.equal(page.all('textarea').length, 0);
    assert.equal(told(page).some((label) => ['Pause', 'Stop', 'Redirect', 'Answer'].includes(label)), false);
    page.close();
});

test('the steps say what was done with what it gave, what goes on, and of an attempt before how it ended and why', async () => {
    const page = await open('/workforce/work/4', one(orderIn('running', { run: { id: 31, state: 'running', attempt: 2, step: 'Margins', steps_done: 1, steps_known: 3, heard_at: '2026-12-22T08:59:00Z', outcome: null, why: null } })));
    const text = read(page);
    for (const said of [/1 of 3/, /Sales by month.*Gave: 4 figures, 1 table, 2 sources, 1 thing not known/, /Margins.*2 tries/, /Words of a model.*Can be left out/, /One earlier attempt.*A source did not answer/]) assert.match(text, said);
    page.close();
});

test('stopping takes a reason and goes with what was seen; work that waits for a yes leads to it', async () => {
    const page = await open('/workforce/work/4', { ...one(orderIn('needs_approval', { decided_at: { what: 'approval', to: '/workforce/work/3' }, waits_for: { what: 'approval', asked: null, at: null } })), [`POST ${HERE}/orders/4/cancel`]: orderIn('cancelled') });
    assert.equal(leads(page, '/workforce/work/3'), true);
    await page.click('Stop');
    assert.match(read(page), /Stop “أرقام الربع الأخير”\?/);
    const field = page.all('textarea').at(-1) ?? page.all('input').at(-1);
    field.value = 'لم يعد مطلوباً';
    await page.fire(field, 'input');
    await page.click('Stop');
    assert.deepEqual(sent(page), [['POST', '/orders/4/cancel', { seen: 3, why: 'لم يعد مطلوباً' }]]);
    page.close();
});

test('whoever looks at a result sends it back to be worked on again, and the button says so before anything is sent', async () => {
    const page = await open('/workforce/work/4', { ...one(orderIn('in_review', { may: ['go_on', 'finish'] })), [`POST ${HERE}/orders/4/go-on`]: orderIn('planned') });
    assert.equal(told(page).includes('Go on'), false);
    await page.click('Send it back');
    assert.match(read(page), /Send this work back\?.*goes back to whoever has it and is open again/);
    assert.deepEqual(sent(page), []);
    await page.click('Send it back');
    assert.deepEqual(sent(page), [['POST', '/orders/4/go-on', { seen: 3 }]]);
    page.close();
});

test('handing work on asks who looks at it then, because sensitive work is not handed on without a person for it', async () => {
    const colleagues = whom().data;
    const taker = colleagues.find((who) => !who.held && !who.may_review);
    const looks = colleagues.find((who) => who.may_review);
    const page = await open('/workforce/work/4', { ...one(orderIn('in_review', { may: ['reassign'], who: null })), [`GET ${HERE}/whom`]: whom(), [`POST ${HERE}/orders/4/reassign`]: orderIn('planned') });
    await page.click('Hand on');
    assert.match(read(page), /Who looks at the result.*Name a person where the work is sensitive/);
    await page.fill('Who takes it on', taker.id);
    await page.fill('What was done', 'The figures are together');
    await page.fill('Who looks at the result', looks.id);
    await page.click('Hand on');
    assert.deepEqual(sent(page), [['POST', '/orders/4/reassign', { to: taker.id, done: 'The figures are together', reviewer: looks.id, seen: 3 }]]);
    page.close();
});

test('work that was held up goes on by one press, and closing says first what follows', async () => {
    const held = await open('/workforce/work/4', { ...one(orderIn('paused', { may: ['go_on'] })), [`POST ${HERE}/orders/4/go-on`]: orderIn('queued') });
    await held.click('Go on');
    assert.deepEqual(sent(held), [['POST', '/orders/4/go-on', { seen: 3 }]]);
    held.close();

    const page = await open('/workforce/work/4', { ...one(orderIn('completed', { may: ['close'] })), [`POST ${HERE}/orders/4/close`]: orderIn('closed') });
    await page.click('Close');
    assert.match(read(page), /Close this work\?.*Nothing more is expected of it. What was done and its results stay/);
    assert.deepEqual(sent(page), []);
    await page.click('Close the work');
    assert.deepEqual(sent(page), [['POST', '/orders/4/close', { seen: 3 }]]);
    page.close();
});

test('work given another aim keeps the one it had, and somebody else meanwhile is told and nothing is lost', async () => {
    const page = await open('/workforce/work/4', { ...one(orderIn('running')), [`POST ${HERE}/orders/4/redirect`]: refused(409, 'It changed meanwhile.') });
    await page.click('Redirect');
    await page.fill('Why it changes', 'سؤال أدق');
    await page.click('Redirect');
    const [[, path, body]] = sent(page);
    assert.deepEqual([path, body.why, body.seen], ['/orders/4/redirect', 'سؤال أدق', 3]);
    assert.match(read(page), /It changed meanwhile/);
    assert.ok(askedOf(page, '/orders/4').length > 1, 'the work is read again');
    page.close();
});

test('whoever reviews finds right what they read: over what was handed in since they are asked again', async () => {
    let seen = 3;
    const page = await open('/workforce/work/4', {
        ...one(null), [`${HERE}/orders/4`]: () => orderIn('in_review', { seen, may: ['finish'] }),
        [`POST ${HERE}/orders/4/finish`]: ({ body }) => { if (body.seen !== 3) return { data: {} }; seen = 5; return refused(409, 'It changed meanwhile.')(); },
    });
    await page.click('It is done');
    await page.fill('What', 'صحيح');
    await page.click('It is done');
    assert.match(read(page), /It changed meanwhile/);
    await page.click('It is done');
    assert.equal(sent(page).length, 1, 'the page is read before it is said again');
    await page.click('It is done');
    assert.deepEqual(sent(page).map(([, , body]) => body), [{ done: 'صحيح', seen: 3 }, { done: 'صحيح', seen: 5 }]);
    page.close();
});

test('work that is not open says how it stands and not what it says; work of another office is not here', async () => {
    const page = await open('/workforce/work/4', one(orderIn('running', { title: null, is_closed_to_you: true, purpose: null, may: [] })));
    assert.match(read(page), /How it stands is shown, and what it says is not/);
    assert.doesNotMatch(read(page), /What was asked/);
    page.close();

    const none = await open('/workforce/work/4', { ...one(refused(404)) });
    assert.match(read(none), /This work is not here/);
    none.close();
});

test('results tell what counts from a draft, and say how many are left out', async () => {
    const page = await open('/workforce/results', { [`${HERE}/results`]: results(undefined, 2) });
    assert.match(read(page), /The margin fell by 2.4%.*Final.*2 results rest on something/);
    assert.match(read(page), /Only a final result has passed its checks/);
    page.close();

    const none = await open('/workforce/results?state=sent_back', { [`${HERE}/results`]: results([]) });
    assert.match(read(none), /No result fits what is chosen here/);
    none.close();
});

test('a result names what it opened in the other centers and leads there, and one that is closed is only said to be there', async () => {
    const opened = [{ kind: 'strategy_plan', title: 'The plan of the year', title_ar: 'خطة السنة', to: '/strategy/plans/3' }, { kind: 'strategy_decision', title: null, title_ar: null, to: null }];
    const page = await open('/workforce/results/9', { [`${HERE}/orders/4/quality`]: workQuality(), [`${HERE}/results/9`]: { data: { ...result().data, opened } } });
    assert.match(page.text(), /What it opened in the other centers[\s\S]*The plan of the year[\s\S]*Plan[\s\S]*Decision[\s\S]*It is closed to you/);
    page.close();
});

test('one result says its answer, what differs first, figures as they came and what is not known with its reason', async () => {
    const page = await open('/workforce/results/9', { [`${HERE}/orders/4/quality`]: workQuality(), [`${HERE}/results/9`]: result() });
    const text = read(page);
    for (const said of [/In short Nour.*Net sales 1,250.500 KWD.*The margin fell by 2.4%.*Does it count Final Held 1 of 2 checks/, /Two answers differ.*What stands out Urgent ?Costs rose/, /Net sales.*1,250.500.*Estimated/, /What is not known.*No cost is recorded.*Delivery cost/, /By shop.*61.50?%.*Not known/, /78 of 81 days/, /The rate of today/, /Agree on delivery prices again/, /Quality.*Result, version 2.*Checks ?Says what is missing ?Holds, with a remark.*3 checks hold.*Accepted/]) assert.match(text, said);
    assert.doesNotMatch(text, /This is a draft/);
    page.close();
});

test('a result that waits for a look is a draft and leads to its review, and only whoever may takes it as a file', async () => {
    const page = await open('/workforce/results/9', { [`${HERE}/orders/4/quality`]: workQuality(), [`${HERE}/results/9`]: result('in_review', { to_review: '/workforce/work/5', may: [] }) });
    assert.match(read(page), /This is a draft/);
    assert.equal(leads(page, '/workforce/work/5'), true);
    assert.equal(told(page).includes('Take it as a file'), false);
    page.close();
});

test('a paused office says so above the work, and one that could not be read offers to try again', async () => {
    const page = await open('/workforce/work', { [`${HERE}/tasks/board`]: board() }, { offices: workforceOffices({ paused: [21] }) });
    assert.match(read(page), /paused/i);
    page.close();

    const failed = await open('/workforce/work', { [`${HERE}/tasks/board`]: refused(500) });
    assert.ok(told(failed).includes('Try again'));
    failed.close();
});

test('every page speaks Arabic', async () => {
    const pages = [
        ['/workforce/work', { [`${HERE}/tasks/board`]: board({ yours: { asks_you: [asking()], stands_still: [working()] } }) }], ['/workforce/work?as=list', { [`${HERE}/tasks`]: tasks() }], ['/workforce/work?to=d12', { [`${HERE}/tasks/board`]: board(), ...giving }],
        ['/workforce/work/4', one(question({ who: RANA, holds_up: [lineOf(8, 'تقرير الشهر')], said: [{ id: 1, kind: 'question', said: 'أي شركة؟', open: null, by: RANA, at: '2026-12-21T08:00:00Z' }] }), { [`${HERE}/results`]: results([resultLine(9, 'in_review')]) })],
        ['/workforce/results', { [`${HERE}/results`]: results(undefined, 1) }], ['/workforce/results/9', { [`${HERE}/orders/4/quality`]: workQuality(), [`${HERE}/results/9`]: result() }],
    ];
    for (const [path, answers] of pages) {
        const page = await open(path, answers, { locale: 'ar' });
        const left = page.all('main').map((piece) => piece.text()).join(' ').match(/[A-Za-z]{4,}/g) ?? [];
        assert.deepEqual([...new Set(left)].filter((word) => !['Excel'].includes(word)), [], `${path} has words of the other language`);
        page.close();
    }
});

test('the whole result stands once among what a file can hold', async () => {
    const page = await open('/workforce/results/9', { [`${HERE}/orders/4/quality`]: workQuality(), [`${HERE}/results/9`]: result('passed', { may: ['file'], formats: ['csv', 'xlsx'], tables: [{ id: 't1', title: { en: 'Sales by month', ar: 'المبيعات' }, columns: [], rows: [] }] }) });
    await page.click('Take it as a file');
    const labels = page.all('option').map((one) => one.text().trim());
    assert.equal(labels.filter((label) => label === labels.find((one) => /whole/i.test(one))).length, 1, labels.join(' | '));
    assert.ok(labels.includes('Sales by month'));
    page.close();
});

test('work that is held says who stopped it, when, why, how far that reaches and where it is lifted', async () => {
    const hold = { is_told: true, asked_at: '2026-12-20T08:00:00Z', to: '/workforce/emergency?office=21', scope: 'office', kind: 'pause', about: null, why: 'The figures are wrong', asked_by: { id: 'u7', being: 'human', name: 'Rana Aziz', name_ar: 'رنا عزيز' } };
    const pages = { permissions: ['workforce.view'] };
    const page = await open('/workforce/work/4', one(orderIn('blocked', { hold, ways: [] })), pages);
    const text = read(page);
    for (const said of [/Rana Aziz/, /20 Dec|Dec 20/, /The figures are wrong/]) assert.match(text, said);
    page.close();

    const closed = await open('/workforce/work/4', one(orderIn('blocked', { hold: { is_told: false, asked_at: '2026-12-20T08:00:00Z', to: null }, ways: [] })), pages);
    assert.match(read(closed), /20 Dec|Dec 20/);
    assert.doesNotMatch(read(closed), /Rana Aziz|figures are wrong/);
    closed.close();
});

test('what stands in the way of work is told by its name, with the way only for whoever may open that page', async () => {
    const ways = [{ key: 'right:sales.view', text: 'Rana Aziz has not got the right to see sales', text_ar: 'ليس لدى رنا عزيز صلاحية عرض المبيعات', open: 'To the people', open_ar: 'إلى المستخدمين', to: '/workforce/costs/budgets' }];
    const answers = one(orderIn('blocked', { why: { key: 'not_permitted', text: 'A right is missing.', text_ar: 'هناك صلاحية ناقصة.' }, hold: null, ways }));
    const page = await openPage('/workforce/work/4', { locale: 'en', answers: { '/auth/me': holderOf([...PAGES, 'workforce.costs.budgets'], { locale: 'en' }), '/workforce/center/offices': workforceOffices(), [`${HERE}/academy/feedback`]: feedback([]), ...answers } });
    assert.match(read(page), /Rana Aziz has not got the right to see sales/);
    assert.equal(leads(page, '/workforce/costs/budgets'), true);
    page.close();

    const other = await open('/workforce/work/4', answers);
    assert.match(read(other), /Rana Aziz has not got the right to see sales/);
    assert.equal(leads(other, '/workforce/costs/budgets'), false);
    other.close();
});

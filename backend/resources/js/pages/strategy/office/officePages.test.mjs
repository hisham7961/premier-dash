/* The executive office: what each page says where something is not known, missing, off or failed, and what is sent. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { NOT_YET, openPage } from '../../../testing/openPage.mjs';
import { strategyCompanies } from '../../../testing/strategy.mjs';

const read = (name) => JSON.parse(readFileSync(new URL(`../../../../../../tools/screens/fixtures/strategy/${name}.json`, import.meta.url)));
const companies = [{ id: 1, name: 'First Trading' }, { id: 2, name: 'Second Trading' }];
const AT = '/strategy/companies/7/office';
const refused = (status, body) => () => new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
const missing = refused(404, { message: 'Not found.' });
const changed = (name, over) => ({ data: { ...read(name).data, ...over } });
const none = { data: [], meta: { total: 0, current_page: 1, per_page: 25, last_page: 1, asked: null } };

const open = (address, answers = {}, over = {}) => openPage(address, {
    companies, selected: [1],
    answers: {
        // What the tower draws beside its own answer, each from the part of the center that says it.
        ...Object.fromEntries([['strategic-health', 'strategic-health'], ['guard', 'guard'], ['opportunities/board', 'opportunities-board'], ['objectives', 'objectives'], ['decisions', 'decisions']].map(([part, name]) => [`/strategy/companies/7/${part}`, read(name)])),
        '/strategy/center/companies': strategyCompanies(), '/strategy/companies/7/choices': { data: {} },
        [`${AT}/tower`]: read('office-tower'), [`${AT}/today`]: read('office-today'), [`${AT}/briefs`]: read('office-briefs'), [`${AT}/briefs/9`]: read('office-briefs-one'),
        [`${AT}/settings`]: read('office-settings'), [`${AT}/people`]: read('office-people'), [`${AT}/sent`]: read('office-sent'),
        [`${AT}/meetings`]: read('office-meetings'), [`${AT}/meetings/3`]: read('office-meetings-one'),
        '/strategy/group/office/tower': read('group-office-tower'), '/ai/status': { data: { ready: true } }, '/ai/capabilities': { data: {} }, ...answers,
    },
    ...over,
});
const sent = (view, end) => view.asked.filter(({ path, method }) => method !== 'GET' && path.endsWith(end)).map(({ body }) => body);

/** Send the form that has this button. */
const submit = (view, label) => view.fire(view.all('form').find((form) => form.text().includes(label)), 'submit');

test('the tower answers its four questions, and what is not known stands apart from what is in order', async () => {
    const view = await open('/strategy?entity=7');
    const text = view.text();

    for (const said of [/What happens inside the company\?/, /What should we do\?/, /Not known yet/, /One part could not be asked/, /The 3 that press most/, /4 points are not known/]) assert.match(text, said);
    await view.click('7 days');
    assert.equal(view.asked.filter(({ path }) => path === `${AT}/tower`).at(-1).query.get('days'), '7');
    view.close();
});

test('the tower is asked before anything else that stands on its page, what takes as long right behind it, and the rest once it has said something', async () => {
    const at = (parts) => parts.map((part) => `/strategy/companies/7/${part}`);
    const [slow, quick] = [at(['strategic-health', 'guard']), at(['opportunities/board', 'objectives', 'decisions'])];
    for (const [answer, under, notYet] of [[NOT_YET, slow, quick], [read('office-tower'), [...slow, ...quick], []], [refused(500, { message: 'Broken.' }), [...slow, ...quick], []]]) {
        const view = await open('/strategy?entity=7', { [`${AT}/tower`]: answer });
        const paths = view.asked.map(({ path }) => path);
        assert.ok(paths.includes(`${AT}/tower`));
        for (const address of under) assert.ok(paths.indexOf(address) > paths.indexOf(`${AT}/tower`), address);
        assert.deepEqual(notYet.filter((address) => paths.includes(address)), []);
        view.close();
    }
});

test('a tower without a card, a line or a matter says which of them is missing, and never that all is well', async () => {
    const { data } = read('office-tower');
    const view = await open('/strategy?entity=7', { [`${AT}/tower`]: { data: { ...data, parts_failed: 0, lines: [], lines_are_of: null, waiting: { first: [], count: 0, parts_that_could_not_say: 2 }, questions: data.questions.map((one) => ({ ...one, cards: [] })) } } });
    const text = view.text();

    assert.match(text, /That does not mean that nothing is there/);
    assert.match(text, /There is no line to show yet/);
    assert.match(text, /2 parts could not say what waits/);
    assert.doesNotMatch(text, /In order/);
    view.close();
});

test('what waits for somebody else is not called a matter of this reader, and does not stand on the signal', async () => {
    const { data } = read('office-tower');
    const first = data.waiting.first.map((one) => ({ ...one, is_theirs: false }));
    const view = await open('/strategy?entity=7', { [`${AT}/tower`]: { data: { ...data, waiting: { ...data.waiting, first } } } });

    assert.match(view.text(), /waits for somebody else/i);
    assert.doesNotMatch(view.text(), /What waits for you/);
    const lit = (page) => ['article', 'section', 'div'].flatMap((tag) => page.all(tag)).filter((one) => /(?:^| )on-signal(?: |$)/.test([one.props.class].flat().join(' ')));
    assert.equal(lit(view).length, 0);
    assert.ok(view.all('a').some((one) => String(one.props.href).startsWith('/strategy/decisions') && one.text().includes('All that waits')));
    view.close();

    const own = await open('/strategy?entity=7');
    assert.equal(lit(own).length, 1, 'and what is theirs does');
    own.close();
});

test('a list that does not hold all that waits says so, also where no more than it holds were counted', async () => {
    const { data } = read('office-tower');
    const tower = (waiting) => ({ [`${AT}/tower`]: { data: { ...data, waiting: { ...data.waiting, ...waiting } } } });
    const said = async (waiting) => { const view = await open('/strategy?entity=7', tower(waiting)); const text = view.text(); view.close(); return text; };
    const shown = data.waiting.first.length;

    assert.match(await said({ count: 240, has_more: true }), new RegExp(`More than 240 matters wait\\. The ${shown} that press most are shown`));
    assert.match(await said({ count: shown, has_more: true }), new RegExp(`More than ${shown} matters wait`));
    assert.doesNotMatch(await said({ count: shown, has_more: false }), /matters? waits?\b.*shown|More than/);

    const none = await said({ first: [], count: 0, has_more: true, parts_that_could_not_say: 0 });
    assert.match(none, /More waits than could be gathered here\./);
    assert.doesNotMatch(none, /Nothing waits for you|More than 0|The 0 that/);
});

test('several companies stand side by side, and one that is left out is named', async () => {
    const view = await open('/strategy?entities=7,8');

    assert.match(view.text(), /Quiet Studio/);
    assert.match(view.text(), /Desert Rose Cafes/);
    assert.ok(view.asked.some(({ path }) => path === '/strategy/group/office/tower'));
    assert.equal(view.asked.some(({ path }) => path === `${AT}/tower`), false);
    view.close();
});

test('beside each other a count stands by its sentence where the sentence does not say it, and a figure of the day of the page has no day of its own', async () => {
    const group = read('group-office-tower'), card = group.data.companies[0].cards.find(({ key }) => key === 'rivals.changes');
    card.count = 1472;
    card.said = { key: 'x', text: 'Not judged by anybody.', text_ar: 'لم يبتّ فيها أحد.' };
    const view = await open('/strategy?entities=7,8', { '/strategy/group/office/tower': group });
    assert.match(view.text(), /1,472\s*Not judged by anybody\./);

    card.said.text = 'Changes: 1,472.';
    const again = await open('/strategy?entities=7,8', { '/strategy/group/office/tower': group });
    assert.match(again.text(), /Changes: .?1,472/);
    assert.doesNotMatch(again.text(), /1,472\s*Changes/);

    const tower = read('office-tower'), [first] = tower.data.questions[0].cards;
    first.as_of = `${tower.data.days.to}T07:10:00+00:00`;
    const one = await open('/strategy?entity=7', { [`${AT}/tower`]: tower });
    const days = one.all('span').filter(({ props }) => String(props.class ?? '').split(' ').includes('fresh'));
    assert.deepEqual(days.filter((day) => day.text().includes('Dec 22')).map(({ props }) => props.class.includes('sr-only')), [true]);
    assert.ok(days.some(({ props }) => !props.class.includes('sr-only')), 'a day of its own is still said');
});

test('a goal says in a word how it goes, beside how much of it is reached', async () => {
    const view = await open('/strategy?entity=7');
    assert.match(view.text(), /Shops open\s*On track\s*50\.0%/);
});

test('a brief says what it does not know, what changed since and which parts are closed', async () => {
    const view = await open('/strategy/briefings/9?entity=7');
    const text = view.text();

    for (const said of [/A newer edition is there/, /does not mean that nothing happened/, /corrected since/, /Not open to you Plans and goals|Not open to you\s*Plans and goals/, /Part of this brief is not open to you/, /Nobody has taken it on yet/]) assert.match(text, said);
    view.close();
});

test('taking a brief on is one press, and a point becomes a task or a question that names it', async () => {
    const view = await open('/strategy/briefings/9?entity=7', { [`POST ${AT}/briefs/9/acknowledge`]: { data: {} }, [`POST ${AT}/briefs/9/tasks`]: { data: { task_id: 5 } }, [`POST ${AT}/briefs/9/decisions`]: { data: { decision_id: 6 } } });
    await view.click('Take it on');
    assert.equal(sent(view, '/acknowledge').length, 1);

    const point = 'Follow up: Dar Al Noor lowered the price of its gift boxes from 18.500 KWD to 14.900 KWD.';
    await view.click(point.replace('Follow up', 'More about'));
    await view.click(point);
    await view.fill('What should come of it?', 'task');
    await view.fill('What has to be done', 'Look at our own price');
    await view.click('Send it on');
    const [task] = sent(view, '/tasks');
    assert.equal(task.title, 'Look at our own price');
    assert.match(task.detail, /^Dar Al Noor lowered the price/);

    await view.click(point);
    await view.fill('What should come of it?', 'decision');
    await view.fill('What kind of decision', 'pricing');
    await view.click('Send it on');
    const [decision] = sent(view, '/decisions');
    assert.deepEqual([decision.kind, decision.fact], ['pricing', read('office-briefs-one').data.sections[2].facts[0].key]);
    view.close();
});

test('who only reads is offered no act, and nothing is asked for them', async () => {
    const view = await open('/strategy/briefings/9?entity=7', {}, { permissions: ['strategy.view'] });

    assert.match(view.text(), /What the guardians found/);
    assert.doesNotMatch(view.text(), /Follow up|As PDF|Put it into words/);
    view.close();

    const list = await open('/strategy/briefings?entity=7', {}, { permissions: ['strategy.view'] });
    assert.doesNotMatch(list.text(), /Have one written/);
    list.close();
});

test('a brief that is not this company\'s is not here', async () => {
    const view = await open('/strategy/briefings/99?entity=7', { [`${AT}/briefs/99`]: missing });
    assert.match(view.text(), /This brief is not here/);
    view.close();
});

test('the page of the day leads with what the day came to, then what is critical, and taking it on is asked for that one alone', async () => {
    const view = await open('/strategy/briefing?entity=7', { [`POST ${AT}/briefs/12/acknowledge`]: { data: {} } });
    const text = view.text();

    assert.ok(text.indexOf('Points in this brief') >= 0 && text.indexOf('Points in this brief') < text.indexOf('Critical in the last two days'));
    const order = ['Points in this brief', 'Critical in the last two days', 'What waits for you', 'What the guardians found', 'What it was written from'].map((words) => text.lastIndexOf(words));
    assert.ok(order.every((at, i) => at >= 0 && (i === 0 || order[i - 1] < at)), `what is critical comes before the rest: ${order.join()}`);
    assert.match(text, /Hamad Al-Mutairi took it on/);
    await view.click('Take it on: Sales of the shop fell three weeks in a row, 22% below the weeks before.');
    assert.equal(view.asked.filter(({ path, method }) => method === 'POST' && path === `${AT}/briefs/12/acknowledge`).length, 1);
    assert.equal(view.asked.filter(({ path }) => path === `${AT}/today`).length, 2);
    view.close();
});

test('what is critical is told on a day that has no brief as well', async () => {
    const view = await open('/strategy/briefing?entity=7', { [`${AT}/today`]: changed('office-today', { brief: null }) });
    assert.match(view.text(), /Critical in the last two days[\s\S]*Sales of the shop fell three weeks in a row[\s\S]*What waits for you/);
    view.close();
});

test('with nothing critical on the list the page says how the last look ended', async () => {
    const today = read('office-today');
    const said = { key: 'x', text: 'Parts that failed in the last look: 2 of 11.', text_ar: 'x' };
    const view = await open('/strategy/briefing?entity=7', { [`${AT}/today`]: { data: { ...today.data, grave: [], looked: { ...today.data.looked, state: 'failed', said } } } });
    assert.match(view.text(), /Critical in the last two days[\s\S]*Parts that failed in the last look: .?2.? of .?11[\s\S]*Last looked/);
    view.close();
});

test('a figure over several books leads to finance only for whoever may add their companies', async () => {
    const brief = read('office-briefs-one');
    const link = '/finance?companies=1,2&range=custom&start=2026-05-01&end=2026-05-31';
    brief.data.sections.forEach(({ facts }) => facts.forEach((fact) => { if (fact.link?.startsWith('/finance')) fact.link = link; }));
    for (const mayAdd of [true, false]) {
        const permissions = ['strategy.view', 'finance.view', ...(mayAdd ? ['reports.view_combined'] : [])];
        const view = await open('/strategy/briefings/9?entity=7', { [`${AT}/briefs/9`]: brief }, { permissions });
        assert.equal(view.all('a').some(({ props }) => String(props.href).includes('/finance?companies=')), mayAdd);
        view.close();
    }
});

test('a brief says how many points of a part it leaves out, and the meeting which books were not read', async () => {
    const brief = read('office-briefs-one');
    brief.data.sections[0].more = 5;
    const view = await open('/strategy/briefings/9?entity=7', { [`${AT}/briefs/9`]: brief });
    assert.match(view.text(), /.?5.? more points of this part are left out/);
    view.close();

    const meeting = read('office-meetings-one');
    const name = (text) => ({ key: 'x', text, text_ar: text });
    Object.assign(meeting.data.answers.find(({ key }) => key === 'missing').not_known, { lines_with_gaps: [name('Net sales')], sources: [{ source: 'invoices', state: 'failed', last_read: null, name: name('Invoices'), state_said: name('reading fails') }] });
    const office = await open('/strategy/office?entity=7&meeting=3', { [`${AT}/meetings/3`]: meeting });
    await office.click(office.all('button').map((one) => one.text().trim()).find((said) => said.startsWith('Which evidence is missing?')));
    assert.match(office.text(), /not known in the line of: Net sales[\s\S]*Invoices: reading fails/);
    office.close();
});

test('without a brief the page says so and offers to have one written, which is followed until it is there', async () => {
    const looked = { state: 'never', at: null, failed: 0, silent: 0, said: { key: 'x', text: 'No look has ended yet.', text_ar: 'x' } };
    const today = { data: { brief: null, grave: [], looked, waiting: { first: [], count: 0, parts_that_could_not_say: 0 } } };
    const written = { data: [read('office-briefs').data[1]], meta: { ...none.meta, asked: 'written' } };
    const view = await open('/strategy/briefing?entity=7', { [`${AT}/today`]: today, [`POST ${AT}/briefs`]: { data: { kind: 'weekly', slot: '2026-12-13' } }, [`${AT}/briefs`]: written });
    await view.click('Have one written');
    await view.fill('Which one', 'weekly');
    await view.click('Have it written');

    assert.equal(sent(view, '/briefs')[0].kind, 'weekly');
    const asked = view.asked.find(({ path, method }) => path === `${AT}/briefs` && method === 'GET');
    assert.equal(asked.query.get('slot'), '2026-12-13');
    assert.match(view.text(), /The brief is there/);
    view.close();
});

test('a brief that could not be written says so, and is not looked for any longer', async () => {
    const view = await open('/strategy/briefings?entity=7', { [`POST ${AT}/briefs`]: { data: { kind: 'daily', slot: '2026-12-20' } }, [`${AT}/briefs`]: (request) => (request.query.get('slot') ? { ...none, meta: { ...none.meta, asked: 'failed' } } : none) });
    assert.match(view.text(), /No brief has been written yet/);
    await view.click('Have one written');
    await view.fill('Which one', 'daily');
    await view.click('Have it written');
    assert.match(view.text(), /could not be written/);
    view.close();
});

test('how somebody is told is kept as it is changed, in their own order, and a missing way has its reason', async () => {
    const kept = read('office-settings');
    const view = await open('/strategy/briefing?entity=7&show=settings', { [`PUT ${AT}/settings`]: ({ body }) => changed('office-settings', body.rhythms ? { rhythms: { ...kept.data.rhythms, weekly: { ...kept.data.rhythms.weekly, is_on: true } } } : {}) });
    assert.match(view.text(), /Asia\/Kuwait/);
    assert.match(view.text(), /Not set up/);
    await view.fill('Weekly', true);
    assert.deepEqual(sent(view, '/settings')[0], { rhythms: { weekly: { is_on: true } } });
    assert.match(view.text(), /Day of the week/);

    await view.fill('Then', 'guard');
    await submit(view, 'Save');
    const { puts_first: first, stand_in_id: standIn } = sent(view, '/settings')[1];
    assert.deepEqual([first, standIn], [['guard'], 4]);
    view.close();
});

test('the list narrows, opens and tells what was sent and by which way it did not arrive', async () => {
    const view = await open('/strategy/briefings?entity=7');
    assert.match(view.text(), /Phone: not set up here/);
    assert.match(view.text(), /E-mail: failed/);
    // Two grave ones of neighbouring days are told apart by what they are about, which leads the row.
    assert.match(view.text(), /The site with our price list stopped answering\.\s*Critical event, 21 December 2026/);
    await view.click('Weekly');
    const lists = () => view.asked.filter(({ path, query }) => path === `${AT}/briefs` && query.get('per_page') !== '1');
    assert.equal(lists().at(-1).query.get('kind'), 'weekly');
    // The block of those nobody took on counts within the same kind, and a press on it lists them.
    assert.deepEqual(['kind', 'answered'].map((key) => view.asked.filter(({ path, query }) => path === `${AT}/briefs` && query.get('per_page') === '1').at(-1).query.get(key)), ['weekly', 'no']);
    await view.fire(view.all('button').find((one) => String(one.props.class).includes('reg__wait')), 'click');
    assert.deepEqual(['kind', 'answered'].map((key) => lists().at(-1).query.get(key)), ['weekly', 'no']);
    view.close();

    const narrowed = await open('/strategy/briefings?entity=7&kind=annual', { [`${AT}/briefs`]: none, [`${AT}/sent`]: none });
    assert.match(narrowed.text(), /Nothing was sent to you yet/);
    await narrowed.click('Show all');
    assert.equal(narrowed.asked.filter(({ path }) => path === `${AT}/briefs`).at(-1).query.get('kind'), null);
    narrowed.close();
});

test('the meeting answers six questions under their names, and asks on about this company and these days', async () => {
    const view = await open('/strategy/office?entity=7', {
        'POST /ai/conversations/ask': { data: { conversation: { id: 77 }, question: { role: 'user', state: 'answered', content: 'Why the shop?', blocks: [], sources: [] }, message: { id: 1, role: 'assistant', state: 'answered', content: 'It is the shop.', blocks: [], sources: [] } } },
        [`PUT ${AT}/meetings/3/conversation`]: { data: {} },
    });
    const text = view.text();
    for (const said of [/Why did performance change\?/, /Which evidence is missing\?/, /Strategy officer/, /One report is gone/]) assert.match(text, said);

    await view.fill('Ask about this brief', 'Why the shop?');
    await submit(view, 'Ask');
    const [body] = sent(view, '/ai/conversations/ask');
    assert.deepEqual(body.context, { kind: 'strategy_company', id: '7', range: { preset: 'custom', start: '2026-12-20', end: '2026-12-20' } });
    assert.deepEqual(sent(view, '/meetings/3/conversation'), [{ conversation_id: 77 }]);
    view.close();
});

test('where the assistant is closed, not set up or without a voice the meeting says which, and still answers', async () => {
    const { asks, voice } = read('office-meetings-one').data;
    const closed = await open('/strategy/office?entity=7', { [`${AT}/meetings/3`]: changed('office-meetings-one', { asks: { ...asks, may_ask: false, context: null } }) });
    assert.match(closed.text(), /Why did performance change\?/);
    assert.equal(closed.asked.some(({ path }) => path.startsWith('/ai/')), false);
    closed.close();

    const view = await open('/strategy/office?entity=7', { '/ai/status': { data: { ready: false } }, [`${AT}/meetings/3`]: changed('office-meetings-one', { voice: { ...voice, hears: false } }) });
    assert.match(view.text(), /assistant is not set up/i);
    assert.match(view.text(), /voice/i);
    view.close();
});

test('a meeting is opened in a language, needs a brief to be opened over, and ends with a yes', async () => {
    const view = await open('/strategy/office?entity=7', { [`${AT}/meetings`]: none, [`POST ${AT}/meetings`]: refused(422, { message: 'No brief.', problems: ['no_brief_yet'], errors: { brief: ['There is no brief yet to hold a meeting over.'] } }) });
    await view.fill('Language', 'ar');
    await submit(view, 'Open the meeting');
    assert.deepEqual(sent(view, '/meetings'), [{ language: 'ar' }]);
    assert.match(view.text(), /no brief yet/i);
    assert.match(view.text(), /Have one written/);
    view.close();

    const room = await open('/strategy/office?entity=7', { [`POST ${AT}/meetings/3/end`]: { data: {} } });
    await room.click('End the meeting');
    assert.equal(sent(room, '/end').length, 0, 'the first press only asks');
    await room.click('End the meeting');
    assert.equal(sent(room, '/end').length, 1);
    room.close();
});

test('somebody else\'s meeting is not here, and the way back leads to one\'s own', async () => {
    const view = await open('/strategy/office?entity=7&meeting=99', { [`${AT}/meetings/99`]: missing });
    assert.match(view.text(), /This meeting is not here/);
    view.close();
});

test('a finished report is laid beside the meeting, and one that failed is not offered', async () => {
    const report = (id, status) => ({ id, status, name: `Report ${id}`, name_ar: `تقرير ${id}`, format: 'xlsx' });
    const view = await open('/strategy/office?entity=7', { '/exports': { data: { reports: [], recent: [report(21, 'completed'), report(30, 'completed'), report(31, 'failed')] } }, [`POST ${AT}/meetings/3/reports`]: { data: {} } });
    await view.click('Lay a report beside it');
    assert.doesNotMatch(view.text(), /Report 31|Report 21/);
    await view.fill('One of my finished reports', '30');
    await view.click('Lay a report beside it');
    assert.deepEqual(sent(view, '/meetings/3/reports'), [{ export_id: 30 }]);
    view.close();
});

test('a page that could not be read offers to try again, and one that is not open says so', async () => {
    const failed = await open('/strategy/briefing?entity=7', { [`${AT}/today`]: refused(500, { message: 'Broken.' }) });
    assert.match(failed.text(), /Try again/);
    failed.close();

    const closed = await open('/strategy/office?entity=7', { [`${AT}/meetings`]: refused(403, { message: 'Not yours.' }) });
    assert.doesNotMatch(closed.text(), /Open the meeting/);
    closed.close();
});

test('every page stands in Arabic, without a key or an English sentence of its own', async () => {
    for (const address of ['/strategy?entity=7', '/strategy/briefing?entity=7', '/strategy/briefing?entity=7&show=settings', '/strategy/briefings?entity=7', '/strategy/briefings/9?entity=7', '/strategy/office?entity=7', '/strategy?entities=7,8']) {
        const view = await open(address, {}, { locale: 'ar' });
        assert.doesNotMatch(view.text(), /strategy\.office\.|Take it on|What waits for you|undefined|\{\w+\}/, address);
        view.close();
    }
});

test('the panel of a dashboard says what presses, and keeps nothing pressing apart from nothing known', async () => {
    const app = (name) => JSON.parse(readFileSync(new URL(`../../../../../../tools/screens/fixtures/${name}.json`, import.meta.url)));
    const drawn = app('dashboard-render');
    const panel = { ...drawn.data.widgets.find(({ state }) => state === 'panel'), kind: 'strategy_tower', source: 'strategy.control-tower', companies: [1, 2] };
    const view = await open('/dashboards', {
        '/analytics/metrics': { data: [] }, '/dashboards': app('dashboards'), '/dashboards/catalogue': app('dashboard-catalogue'), '/dashboards/1': app('dashboard-show'),
        '/dashboards/1/render': { ...drawn, data: { ...drawn.data, widgets: [panel] } }, '/strategy/center/pressing': read('center-pressing'),
    });
    // The panel is fetched with the first dashboard that has it.
    await import('../../../components/strategy/office/TowerInShort.vue');
    await view.settle?.();
    const text = view.text();

    assert.match(text, /Changes of high significance that nobody has judged yet/);
    assert.match(text, /2 more matters/);
    assert.match(text, /Nothing that presses is known\. 4 matters are not known/);
    assert.match(text, /One company is left out/);
    assert.deepEqual(view.asked.find(({ path }) => path === '/strategy/center/pressing').query.getAll('companies[]'), ['1', '2']);
    view.close();
});

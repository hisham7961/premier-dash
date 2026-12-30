/* Asking the Chief of Staff, the projects of an office, and one of them in its states. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../../testing/openPage.mjs';
import { holderOf, workforceOffices } from '../../../testing/workforce.mjs';
import { asks, became, plan, planFor, playbooks, project, projectLine, projects, SAMI, steps, versionOf } from '../../../testing/workforceChief.mjs';
import { costOf } from '../../../testing/workforceCost.mjs';
import { message, messages } from '../../../testing/workforceTalk.mjs';
import { methods, result, resultLine, whom } from '../../../testing/workforceWork.mjs';

const HERE = '/workforce/offices/21';
const PAGES = ['workforce.ask', 'workforce.projects', 'workforce.projects.item', 'workforce.work', 'workforce.work.item', 'workforce.results.item', 'workforce.staff.item', 'workforce.staff', 'workforce.messages.one'];
const refused = (status, message = 'Not here.', more = {}) => () => new Response(JSON.stringify({ message, details: [{ en: message, ar: message }], ...more }), { status });
const open = (path, answers, { locale = 'en', offices = workforceOffices(), ...held } = {}) => openPage(path, {
    locale, answers: { '/auth/me': holderOf(PAGES, { locale, ...held }), '/workforce/center/offices': offices, [`${HERE}/playbooks`]: playbooks(), [`${HERE}/whom`]: whom(), [`${HERE}/methods`]: methods(), ...answers },
});
const one = (answer, more = {}) => ({ [`${HERE}/projects/4`]: answer, [`${HERE}/costs/of/project/4`]: costOf(), [`${HERE}/messages`]: messages([]), ...more });
const read = (page) => page.text().replace(/\s+/g, ' ');
const told = (page) => page.all('button').map((piece) => piece.text());
const leads = (page, to) => page.all('a').some((link) => [link.props.href, link.props.to].includes(to));
const sent = (page) => page.asked.filter(({ method, path }) => method !== 'GET' && path.startsWith('/workforce/')).map(({ path, body }) => [path.replace(HERE, ''), body]);
const matches = (page, all) => all.forEach((said) => assert.match(read(page), said));
async function write(page, words) {
    await page.fill('What do you need?', words);
    await page.fire(page.all('form')[0], 'submit');
}

test('a wish in own words becomes a plan at once: who does what, what waits, what it costs, will not do and misses', async () => {
    const page = await open('/workforce/ask', { [`POST ${HERE}/ask`]: { data: plan() } });
    assert.match(read(page), /What can be asked for.*Launch of a brand or a line/);
    await write(page, 'Assess launching hair care in Saudi Arabia');
    assert.deepEqual(sent(page), [['/ask', { request: 'Assess launching hair care in Saudi Arabia' }]]);
    matches(page, [
        /What was understood.*Saudi Arabia You said it/, /What is known of the market Sami/, /Nobody has the role Opportunity Scout/, /The plan goes on without this part, and the result says so/, /How it fits Reem.*Waits for: What is known of the market/,
        /No cost: only the built-in engines work/, /At most 12 parts, 4 at the same time, 3 attempts/, /Asked for, and it will not happen It orders nothing/, /It pays nothing/, /What is missing/, /The decision board decides/, /Nothing begins before the plan is approved/,
    ]);
    page.close();
});

test('nothing is sent without words, and what the server refuses is said by the field', async () => {
    const page = await open('/workforce/ask', { [`POST ${HERE}/ask`]: refused(422, 'This cannot be planned.') });
    await write(page, ' ');
    assert.deepEqual(sent(page), []);
    await write(page, 'Something odd');
    assert.match(read(page), /This cannot be planned/);
    assert.doesNotMatch(read(page), /What was understood/);
    page.close();
});

test('one question comes first, its answer goes with the same words, and the plan follows', async () => {
    const page = await open('/workforce/ask', { [`POST ${HERE}/ask`]: ({ body }) => ({ data: body.known?.countries ? plan() : asks() }) });
    await write(page, 'We want to enter a new market');
    matches(page, [/One question first.*Which countries are meant\? Kuwait Saudi Arabia/]);
    assert.doesNotMatch(read(page), /Ask for this work/, 'what still asks cannot be kept');
    const before = sent(page).length;
    await page.fire(page.all('form').at(-1), 'submit');
    assert.equal(sent(page).length, before, 'no answer is no answer');
    const box = page.all('input').find((piece) => piece.props.type === 'checkbox');
    box.checked = true;
    await page.fire(box, 'change');
    await page.fire(page.all('form').at(-1), 'submit');
    assert.deepEqual(sent(page).at(-1), ['/ask', { request: 'We want to enter a new market', known: { countries: ['KW'] } }]);
    assert.match(read(page), /Ask for this work/);
    page.close();
});

test('who is missing is settled by one press, and what was settled goes with the words when they are asked for', async () => {
    const page = await open('/workforce/ask', { [`POST ${HERE}/ask`]: planFor, [`POST ${HERE}/projects`]: project('proposed'), ...one(project('proposed')) });
    await write(page, 'Assess launching hair care');
    await page.click('Give it to Sami');
    assert.deepEqual(sent(page).at(-1), ['/ask', { request: 'Assess launching hair care', known: { who: { demand: SAMI.id } } }]);
    await page.fire(page.all('form').at(-1), 'submit');
    const [path, body] = sent(page).at(-1);
    assert.deepEqual([path, body.request, body.known], ['/projects', 'Assess launching hair care', { who: { demand: SAMI.id } }]);
    page.close();
});

test('a model is asked once: what it said goes along afterwards, and the wish for it does not', async () => {
    const page = await open('/workforce/ask', { [`POST ${HERE}/ask`]: planFor });
    await write(page, 'Assess launching hair care');
    await page.click('Try with an AI model');
    assert.deepEqual(sent(page).at(-1)[1].known, { model: true });
    await page.click('Give it to Sami');
    const proposed = { by: 'model-x', playbook: 'launch' };
    assert.deepEqual(sent(page).at(-1)[1].known, { proposed, who: { demand: SAMI.id } });
    page.close();
});

test('the time a plan is about is said with its days and with where it is from', async () => {
    const days = { from: '2026-11-01', to: '2026-11-30' };
    const page = await open('/workforce/ask', { [`POST ${HERE}/ask`]: { data: plan({ understood: { period: { range: 'last_month' }, days, period_from: { key: 'usual', text: 'The usual', text_ar: 'المعتاد' } } }) } });
    await write(page, 'Monthly review of finance');
    assert.match(read(page), /Last month From .*1.* to .*30.*The usual/);
    page.close();
});

test('other words are another request: the plan in view is said to be of the former ones, and cannot be sent', async () => {
    const page = await open('/workforce/ask', { [`POST ${HERE}/ask`]: { data: plan() } });
    await write(page, 'Assess launching hair care');
    await page.click('Leave it out');
    await page.fill('What do you need?', 'Something else entirely');
    const button = page.all('button').find((piece) => piece.text() === 'Send the request');
    assert.ok(![undefined, null, false].includes(button.props.disabled));
    await page.fire(page.all('form')[0], 'submit');
    assert.deepEqual(sent(page).at(-1), ['/ask', { request: 'Something else entirely' }], 'what was settled belonged to the former words');
    page.close();
});

test('whoever may not give work reads what can be asked for, and finds no field', async () => {
    const page = await open('/workforce/ask', { [`${HERE}/playbooks`]: playbooks([]) }, { permissions: ['workforce.view'] });
    assert.equal(page.all('textarea').length, 0);
    assert.match(read(page), /Launch of a brand or a line/);
    page.close();
});

test('a way that needs nothing said besides is asked for with one press, and one that asks for more is not offered so', async () => {
    const [launch] = playbooks().data;
    const ways = { data: [launch, { ...launch, key: 'morning', name: 'The morning', fits: true, takes: [] }, { ...launch, key: 'collecting', name: 'Collecting', fits: false, takes: [] }], meta: { may: ['ask'] } };
    const page = await open('/workforce/ask', { [`${HERE}/playbooks`]: ways, [`POST ${HERE}/ask`]: { data: plan() } });
    assert.match(read(page), /Ready to ask The morning/);
    assert.doesNotMatch(read(page), /Ready to ask.*(Launch|Collecting).*What can be asked for/);
    await page.fire(page.all('button').find((piece) => /^The morning/.test(piece.text())), 'click');
    assert.deepEqual(sent(page), [['/ask', { request: 'The morning', known: { playbook: 'morning' } }]]);
    page.close();
});

test('an office that is off is asked nothing, and one that is paused says so and is still read', async () => {
    for (const path of ['/workforce/ask', '/workforce/projects', '/workforce/projects/4']) {
        const off = await open(path, {}, { offices: workforceOffices({ off: [21, 22, 30] }) });
        assert.equal(off.asked.some(({ path: asked }) => /offices\/\d+\/(playbooks|projects|ask)/.test(asked)), false, path);
        assert.match(read(off), /off/i);
        off.close();
    }
    const paused = await open('/workforce/projects', { [`${HERE}/projects`]: projects([projectLine(4, 'running')]) }, { offices: workforceOffices({ paused: [21] }) });
    matches(paused, [/paused/i, /Project 4 .*Under way/]);
    paused.close();
});

test('the projects stand in the order of what comes first, with why, how far each is and who answers for it', async () => {
    const rows = [
        projectLine(4, 'to_decide', { title: 'إطلاق العناية بالشعر', steps: { all: 3, done: 2, without: 1 }, due_on: '2026-12-29', comes_first: { weight: 50, because: [{ key: 'due', weight: 29, text: 'It is due in 7 days', text_ar: 'موعده بعد 7 أيام' }, { key: 'pressed', weight: 1, text: 'Its priority is normal', text_ar: 'عادية' }] } }),
        projectLine(5, 'planning'),
    ];
    const page = await open('/workforce/projects', { [`${HERE}/projects`]: projects(rows, { counts: { to_decide: 1, planning: 1, completed: 7 } }) });
    matches(page, [/Open \(2\) Over \(7\)/, /Comes first إطلاق العناية بالشعر .*Why here:.*It is due in 7 days/, /On their way .*إطلاق العناية بالشعر .*Waits for a decision.*2 of 3.*1 part left out/, /Project 5 .*Being planned.*No plan is in force yet/]);
    assert.doesNotMatch(read(page), /priority is normal/);
    assert.equal(leads(page, '/workforce/projects/4'), true);
    const last = () => Object.fromEntries(page.asked.filter(({ path }) => path === `${HERE}/projects`).at(-1).query);
    assert.equal(last().state, 'open');
    await page.click('Over (7)');
    assert.equal(last().state, 'over');
    page.close();
});

test('an office without projects invites whoever may; a list that cannot be read shows no nought', async () => {
    const page = await open('/workforce/projects', { [`${HERE}/projects`]: projects([]) });
    assert.match(read(page), /Nothing was asked of the Chief of Staff yet/);
    assert.equal(told(page).filter((label) => label === 'Ask for something').length, 2);
    page.close();
    const reader = await open('/workforce/projects', { [`${HERE}/projects`]: projects([], { may: [] }) });
    assert.equal(told(reader).includes('Ask for something'), false);
    reader.close();
    const failed = await open('/workforce/projects', { [`${HERE}/projects`]: refused(500) });
    assert.doesNotMatch(read(failed), /\(0\)|Nothing was asked/);
    assert.ok(told(failed).some((label) => /again/i.test(label)));
    failed.close();
});

test('a proposed plan is read and approved with what was seen; a change meanwhile is told and read again', async () => {
    const proposed = project('proposed', { proposed: versionOf(1, 'proposed'), may: ['accept', 'refuse', 'change', 'cancel'] });
    const page = await open('/workforce/projects/4', one(proposed, { [`POST ${HERE}/projects/4/accept`]: refused(409, 'It changed meanwhile.') }));
    matches(page, [/Waits for approval/, /What is known of the market Sami/, /What is missing/]);
    assert.doesNotMatch(read(page), /0 of/, 'no plan is in force, so nothing is counted');
    const reads = () => page.asked.filter(({ method, path }) => method === 'GET' && path === `${HERE}/projects/4`).length;
    const before = reads();
    await page.click('Approve and begin');
    assert.deepEqual(sent(page), [], 'it is asked once more first');
    await page.click('Approve and begin');
    assert.deepEqual(sent(page), [['/projects/4/accept', { seen: 3, number: 1 }]]);
    assert.match(read(page), /It changed meanwhile/);
    assert.ok(reads() > before);
    page.close();
});

test('each part tells how it stands by its piece of work alone', async () => {
    const underWay = steps({
        market: became('completed', { attempts: 2, began_at: '2026-12-22T09:00:00Z', ended_at: '2026-12-22T09:05:00Z', result: { id: 9, to: '/workforce/results/9' } }), demand: { ...became(null), order_id: null, to: null, left_out: { key: 'nobody_has_this_role', text: 'Nobody has this role.', text_ar: 'لا أحد في هذا الدور.' } }, fit: became('blocked', { why: { key: 'a_source_is_silent', text: 'A source did not answer.', text_ar: 'لم يجب مصدر.' } }),
    });
    const page = await open('/workforce/projects/4', one(project('stuck', { steps: { all: 3, done: 1, without: 1 }, plan: versionOf(1, 'accepted', { steps: underWay }), may: ['without', 'change', 'cancel'], order_id: 30 })));
    matches(page, [/Where it stands Held up/, /1 of 3.*1 part left out/, /What is known of the market Completed.*Done.*2 attempts/, /What public sources say Left out.*Nobody has this role/, /How it fits.*A source did not answer/]);
    assert.equal(leads(page, '/workforce/results/9'), true);
    assert.equal(told(page).includes('Approve and begin'), false);
    page.close();
});

test('a yes counts for the result and the plan that were read: over another one it is asked again, with what was written', async () => {
    let seen = 3;
    const moves = ({ body }) => {
        if (body.seen !== 3) return project('completed');
        seen = 4;

        return refused(409, 'It changed meanwhile.')();
    };
    const line = { ...resultLine(9, 'passed'), is_closed_to_you: false };
    const done = { steps: { all: 3, done: 3, without: 0 }, plan: versionOf(1, 'accepted'), result: line, may: ['decide'] };
    const ofResult = await open('/workforce/projects/4', { ...one(null), [`${HERE}/projects/4`]: () => project('to_decide', { ...done, seen }), [`${HERE}/results/9`]: result(), [`POST ${HERE}/projects/4/decide`]: moves });
    await ofResult.click('Do not accept it');
    await ofResult.fill('What is wrong with it', 'The costs are missing');
    await ofResult.click('Do not accept it');
    assert.match(read(ofResult), /It changed meanwhile/);
    assert.doesNotMatch(read(ofResult), /What is wrong with it/, 'what is new is read first');
    await ofResult.click('Do not accept it');
    await ofResult.click('Do not accept it');
    assert.deepEqual(sent(ofResult).map(([, body]) => body), [{ yes: false, note: 'The costs are missing', seen: 3 }, { yes: false, note: 'The costs are missing', seen: 4 }]);
    ofResult.close();

    seen = 3;
    const ofPlan = await open('/workforce/projects/4', { ...one(null), [`${HERE}/projects/4`]: () => project('proposed', { seen, proposed: versionOf(seen === 3 ? 1 : 2, 'proposed'), may: ['accept'] }), [`POST ${HERE}/projects/4/accept`]: moves });
    await ofPlan.click('Approve and begin');
    await ofPlan.click('Approve and begin');
    await ofPlan.click('Approve and begin');
    assert.deepEqual(sent(ofPlan), [['/projects/4/accept', { number: 1, seen: 3 }]], 'the second plan is asked about before it is approved');
    await ofPlan.click('Approve and begin');
    assert.deepEqual(sent(ofPlan)[1], ['/projects/4/accept', { number: 2, seen: 4 }]);
    ofPlan.close();
});

test('the result is decided with a note and what follows; where the board or an approval decides, the way there is shown', async () => {
    const line = { ...resultLine(9, 'passed'), is_closed_to_you: false };
    const done = { steps: { all: 3, done: 3, without: 0 }, plan: versionOf(1, 'accepted'), result: line };
    const page = await open('/workforce/projects/4', one(project('to_decide', { ...done, may: ['decide'] }), { [`${HERE}/results/9`]: result(), [`POST ${HERE}/projects/4/decide`]: project('completed') }));
    assert.match(read(page), /The joined result/);
    await page.click('Do not accept it');
    await page.click('Do not accept it');
    assert.deepEqual(sent(page), [], 'a no says why');
    await page.fill('What is wrong with it', 'The costs are missing');
    await page.click('Do not accept it');
    assert.deepEqual(sent(page), [['/projects/4/decide', { seen: 3, yes: false, note: 'The costs are missing' }]]);
    page.close();

    const lies = await open('/workforce/projects/4', one(project('to_decide', { ...done, lies_with: { kind: 'strategy_decision', id: 5, to: '/workforce/projects' }, led_to: [{ kind: 'order', id: 41, to: '/workforce/work/41' }] }), { [`${HERE}/results/9`]: refused(404) }));
    assert.equal(told(lies).includes('Accept the result'), false);
    assert.equal(leads(lies, '/workforce/work/41'), true);
    assert.match(read(lies), /The joined result/, 'a result that cannot be read does not take the project away');
    lies.close();
});

test('what was written about a project stands on its page, and is written from there', async () => {
    const page = await open('/workforce/projects/4', one(project('completed', { plan: versionOf(1, 'accepted') }), { [`${HERE}/messages`]: messages([message(50, { words: 'The launch moves to March.' })]) }));
    assert.match(read(page), /Messages about this.*Write a message.*The launch moves to March\./);
    assert.ok(page.asked.some(({ path, query }) => path === `${HERE}/messages` && query.get('project') === '4'));
    page.close();
});

test('a change needs a change, and becomes a version with what was settled before', async () => {
    const page = await open('/workforce/projects/4', one(project('proposed', { proposed: versionOf(1, 'proposed', { understood: { known: { country: 'SA' } } }), may: ['change'] }), { [`POST ${HERE}/projects/4/plans`]: project('proposed') }));
    await page.click('Change the plan');
    await page.click('Change the plan');
    assert.deepEqual(sent(page), []);
    assert.match(read(page), /Change something first/);
    const box = page.all('input').find((piece) => piece.props.type === 'checkbox');
    box.checked = true;
    await page.fire(box, 'change');
    await page.click('Change the plan');
    assert.deepEqual(sent(page), [['/projects/4/plans', { seen: 3, known: { country: 'SA', without: ['market'] } }]]);
    page.close();
});

test('a version is read when it is asked for, a project of another office is not here, and all is there in Arabic', async () => {
    const page = await open('/workforce/projects/4', one(project('refused', { note: 'Too dear', plans: [versionOf(1, 'refused')] }), { [`${HERE}/projects/4/plans/1`]: { data: versionOf(1, 'refused') } }));
    assert.match(read(page), /Too dear/);
    assert.equal(page.asked.some(({ path }) => path.endsWith('/plans/1')), false);
    await page.click('Read it');
    assert.match(read(page), /What is known of the market/);
    page.close();

    const none = await open('/workforce/projects/4', one(refused(404)));
    assert.match(read(none), /This project is not here/);
    none.close();

    const arabic = await open('/workforce/projects/4', one(project('proposed', { proposed: versionOf(1, 'proposed'), may: ['accept'] })), { locale: 'ar' });
    matches(arabic, [/ما يُعرف عن السوق سامي/, /ينتظر: ما يُعرف عن السوق/, /ما ينقص/]);
    assert.doesNotMatch(read(arabic), /workforce\.chief|undefined|\[object/);
    arabic.close();
});

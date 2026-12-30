/* The people and the employees of an office on the screen: the tree, one employee part by part, one colleague, and what waits for the reader. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { openPage } from '../../../testing/openPage.mjs';
import { strategyCompanies } from '../../../testing/strategy.mjs';
import { inbox, roundList, work } from '../../../testing/legalWork.mjs';
import { legalEntities } from '../../../testing/legal.mjs';
import { employee } from '../../../testing/workforceAcademy.mjs';
import { holderOf, workforceOffices } from '../../../testing/workforce.mjs';
import { methods, whom } from '../../../testing/workforceWork.mjs';
import { adviceForm, adviceKey } from '../../../testing/workforceQuality.mjs';
import { PEOPLE_PAGES, mine, oneColleague, organisation, peopleAnswers, whole } from '../../../testing/workforcePeople.mjs';

const O = '/workforce/offices/21';
const open = (path, answers = {}, { locale = 'en', pages = [], permissions } = {}) => openPage(path, {
    locale,
    // Until the list of the server is written again and names them.
    answers: { [`${O}/academy/employees/13`]: employee(), '/auth/me': holderOf([...PEOPLE_PAGES, ...pages], { locale, permissions }), '/workforce/center/offices': { data: workforceOffices() }, ...peopleAnswers(), ...answers },
});
const sent = (page) => page.asked.filter(({ method, path }) => method !== 'GET' && path.startsWith('/workforce/')).map(({ method, path, body }) => [method, path, body]);
const clean = (text) => text.replace(/[\u2060\u2066-\u2069]/g, '').trim();
const buttons = (page) => page.all('button').map((piece) => clean(piece.props['aria-label'] ?? piece.text()));
const press = (page, name) => page.fire(page.all('button').find((piece) => name.test(clean(piece.props['aria-label'] ?? piece.text()))), 'click');
const refusal = (status, body = {}) => () => new Response(JSON.stringify(body), { status });

test('the tree tells who stands under whom, who reviews, and that somebody no longer reaches the office', async () => {
    const page = await open('/workforce/organisation');
    const said = clean(page.text());
    for (const line of [/Lina Haddad/, /Layla/, /Reviewed by Omar Saleh/, /No longer reaches this office/, /AI employee/, /Colleague/]) assert.match(said, line);
    assert.ok(said.indexOf('Layla') < said.indexOf('Majed'));
    await page.click('By department');
    assert.match(clean(page.text()), /Without a department/);
    page.close();
});

test('an office without departments and without employees is still a tree of its people', async () => {
    const page = await open('/workforce/organisation', { [`${O}/organisation`]: organisation({ nodes: organisation().data.nodes.slice(0, 1), departments: [], empty: [], former: { total: 0, people: [], employees: [] }, may: [] }) });
    assert.match(page.text(), /Lina Haddad/);
    assert.ok(!buttons(page).some((one) => /Move|Fill/.test(one)));
    page.close();
});

test('a large team is folded, and says how many it is', async () => {
    const nodes = organisation().data.nodes;
    const many = Array.from({ length: 60 }, (_, index) => ({ ...nodes[4], id: `d${100 + index}`, name: `Helper ${index}`, under: 'd12' }));
    const page = await open('/workforce/organisation', { [`${O}/organisation`]: organisation({ nodes: [...nodes, ...many] }) });
    assert.doesNotMatch(page.text(), /Helper 7/);
    assert.match(clean(page.text()), /61/);
    await press(page, /Layla/);
    assert.match(page.text(), /Helper 7/);
    page.close();
});

test('an employee is told with its lines, its work and its results, and only the acts the server offers', async () => {
    const page = await open('/workforce/employees/13');
    const said = clean(page.text());
    for (const line of [/Accountant/, /Lina Haddad/, /Omar Saleh/, /Work 31/, /Week of the bank/, /Read the books/, /Works/]) assert.match(said, line);
    assert.ok(buttons(page).includes('Promote') && !buttons(page).includes('Bring back'));
    page.close();
    const reader = await open('/workforce/employees/13', { [`${O}/deployments/13`]: whole(13, { may: [] }) });
    assert.ok(!buttons(reader).some((one) => /Promote|Pause|Retire/.test(one)));
    reader.close();
});

test('a move says what it changes before it is done, and is sent with the reason and nothing that was only looked at', async () => {
    const page = await open('/workforce/employees/13', { [`POST ${O}/deployments/13/promotion`]: whole() });
    await page.click('Promote');
    await page.fill('Level', '3');
    await page.fill('Reason', 'Its work was right for a quarter');
    // What it changes is asked a moment after the last letter, and drawn with the next thing that happens.
    await new Promise((done) => { setTimeout(done, 400); });
    await page.fill('Reason', 'Its work was right for a quarter');
    assert.match(clean(page.text()), /Level[\s\S]*Level 2[\s\S]*Level 3/);
    assert.equal(page.asked.filter(({ path }) => path.endsWith('/moves')).at(-1).query.get('level'), '3');
    await page.fire(page.all('button').findLast((piece) => clean(piece.text()) === 'Promote'), 'click');
    assert.deepEqual(sent(page), [['POST', `${O}/deployments/13/promotion`, { lock_version: 5, reason: 'Its work was right for a quarter', level: 3 }]]);
    page.close();
});

test('an advice opens the act it means with its reason beside it, and what was done leads back to it', async () => {
    const because = ['3 pieces of work with a critical finding in 90 days'];
    const page = await open(`/workforce/employees/13?act=suspended&advice=${adviceKey('hold')}`, {
        [`${O}/quality/advice/${adviceKey('hold')}`]: adviceForm('hold', {}, because), [`POST ${O}/deployments/13/moves`]: whole(), [`POST ${O}/quality/advice/carried-out`]: { data: { id: 5 } },
    });
    assert.match(clean(page.text()), /What speaks for it[\s\S]*3 pieces of work with a critical finding/);
    assert.deepEqual(sent(page), [], 'Opening changes nothing');
    assert.equal('advice' in page.where().query, false, 'Read again, the page opens nothing');
    await page.fire(page.all('button').findLast((piece) => clean(piece.text()) === 'Pause'), 'click');
    assert.deepEqual(sent(page), [['POST', `${O}/deployments/13/moves`, { to: 'suspended', lock_version: 5, reason: because[0] }], ['POST', `${O}/quality/advice/carried-out`, { note: 'sealed-note' }]]);
    page.close();
});

test('an advice to move work ticks the pieces it means, and another choice is the reader\'s', async () => {
    const orders = [[44, 'Prices of the rivals', true], [43, null, false], [42, 'Review of the month', true]].map(([id, title, ticked]) => ({ id, title, title_ar: title, ticked }));
    const page = await open(`/workforce/employees/13?act=hand_over&advice=${adviceKey('move_work')}`, {
        [`${O}/quality/advice/${adviceKey('move_work')}`]: adviceForm('move_work', { to: 'd12', orders }, ['14 open pieces of work here', '1 open there']),
        [`POST ${O}/deployments/13/hand-over`]: { data: { handed: 2, left: [] } }, [`POST ${O}/quality/advice/carried-out`]: { data: { id: 6 } },
    }, { permissions: ['workforce.view', 'workforce.assign'] });
    assert.match(clean(page.text()), /Which work[\s\S]*Prices of the rivals[\s\S]*Work that is closed to you[\s\S]*14 open pieces of work here/, 'what speaks for it stands over the act');
    await page.fire(page.all('button').findLast((piece) => /^Hand/.test(clean(piece.text()))), 'click');
    const [handed, back] = sent(page);
    assert.deepEqual([handed[1], handed[2].to, handed[2].orders], [`${O}/deployments/13/hand-over`, 'd12', [44, 42]]);
    assert.deepEqual(back[2], { note: 'sealed-note' });
    page.close();
});

test('an advice that no longer stands opens nothing', async () => {
    const page = await open(`/workforce/employees/13?act=retired&advice=${adviceKey('hold')}`, { [`${O}/quality/advice/${adviceKey('hold')}`]: refusal(404) });
    assert.equal(/What speaks for it|Retire Farid/.test(clean(page.text())), false);
    assert.deepEqual(sent(page), []);
    page.close();
});

test('a part that fails, is closed or is not there yet never takes the page with it', async () => {
    const page = await open('/workforce/employees/13', { [`${O}/orders`]: refusal(500), [`${O}/results`]: refusal(403, { reason: 'x' }) });
    assert.match(page.text(), /Accountant/);
    assert.match(page.text(), /Read the books/);
    page.close();
    const told = await open('/workforce/employees/13?part=learned');
    assert.match(clean(told.text()), /Right results\s*98.4%[\s\S]*Accepted the first time\s*90%[\s\S]*Finished on time\s*92.5%[\s\S]*2 of 9\s*Too few to give a share[\s\S]*Nothing was forecast[^.]*\.\s*Forecast against/);
    told.close();
    const later = await open('/workforce/employees/13?part=learned', { [`${O}/performance/13`]: refusal(404) });
    assert.match(later.text(), /Majed/);
    assert.doesNotMatch(later.text(), /How good/);
    later.close();
    const poor = await open('/workforce/employees/13?part=terms', {}, { permissions: ['workforce.view'] });
    assert.match(poor.text(), /Reads the bank every morning/);
    assert.ok(!poor.asked.some(({ path }) => path.includes('/costs/')));
    poor.close();
});

test('work is given from the page of an employee and of a colleague, by whoever may give it', async () => {
    const here = { [`${O}/whom`]: { data: [{ ...whom().data[0], id: 'd13', name: 'Majed', name_ar: 'ماجد' }, { ...whom().data.at(-1), id: 'u3', name: 'Omar Saleh', name_ar: 'عمر صالح' }] }, [`${O}/choices`]: { data: {} }, [`${O}/methods`]: methods() };

    for (const [path, name] of [['/workforce/employees/13', /Give work to Majed/], ['/workforce/people/3', /Give work to Omar Saleh/]]) {
        const page = await open(path, here, { permissions: ['workforce.view', 'workforce.assign'] });
        await page.click('Give work');
        assert.match(clean(page.text()), name);
        assert.equal(page.where().path, path);
        page.close();
        const reader = await open(path, here, { permissions: ['workforce.view'] });
        assert.ok(!buttons(reader).includes('Give work'));
        reader.close();
    }
});

test('its history says who, when and why, and goes further back', async () => {
    const page = await open('/workforce/employees/13?part=history');
    assert.match(page.text(), /Its work was right for a quarter/);
    await page.click('Earlier');
    assert.equal(page.asked.filter(({ path }) => path.endsWith('/history')).at(-1).query.get('before'), '4');
    page.close();
});

test('an officer shows what its own center says and leads there', async () => {
    const page = await open('/workforce/employees/15');
    assert.match(clean(page.text()), /Lina Haddad/);
    assert.ok(page.asked.some(({ path }) => path === `${O}/deployments/15/officer`));
    page.close();
});

test('an employee that is not here says so', async () => {
    const page = await open('/workforce/employees/99', { [`${O}/deployments/99`]: refusal(404) });
    assert.doesNotMatch(page.text(), /Accountant/);
    assert.match(page.text(), /not here/);
    page.close();
});

test('a colleague is found by the number of the account and offered what may be done', async () => {
    const page = await open('/workforce/people/3');
    const said = clean(page.text());
    for (const line of [/Omar Saleh/, /Busy/, /Purchasing lead/, /Needs the permission “Set budgets”/]) assert.match(said, line);
    assert.ok(buttons(page).includes('Hand over their work') && !buttons(page).includes('Say how you stand'));
    page.close();
    const lost = await open('/workforce/people/3', { [`${O}/colleagues/3`]: oneColleague({ reaches_the_office: false }, { may: ['leave'] }) });
    assert.match(lost.text(), /No longer reaches this office/);
    lost.close();
});

test('somebody leaves to a person who is here, never to themselves or to whoever no longer reaches the office', async () => {
    const page = await open('/workforce/people/3', { [`POST ${O}/people/30/leave`]: { data: {} } });
    await page.click('Leaves the office');
    assert.match(clean(page.text()), /Omar Saleh leaves the office/);
    const choices = page.all('option').map((piece) => piece.text());
    assert.ok(choices.includes('Lina Haddad') && !choices.includes('Huda Nasser') && !choices.includes('Omar Saleh'));
    await page.fill('Who has it from now on', '1');
    await page.click('Let them leave');
    assert.deepEqual(sent(page), [['POST', `${O}/people/30/leave`, { successor_user_id: '1', lock_version: 2 }]]);
    page.close();
});

test('a colleague who is yet to begin is told by the day they begin on, and one whose last day is over by what waits still', async () => {
    const day = (over) => open('/workforce/people/3', { [`${O}/colleagues/3`]: oneColleague({ may: [] }, { here: false, ...over }) });
    const comes = await day({ begins_later: true, from_on: '2027-08-01', may: ['change'] });
    assert.match(clean(comes.text()), /Begins on [^.]*2027/);
    assert.doesNotMatch(comes.text(), /Worked here until/);
    comes.close();
    const left = await day({ until_on: '2027-06-30', may: ['leave'] });
    assert.match(clean(left.text()), /Worked here until [^.]*2027[\s\S]*waits for somebody to take it over/);
    left.close();
});

test('work is handed over with a name for each respect there is some in, and for no other', async () => {
    const page = await open('/workforce/people/3', { [`${O}/colleagues/3`]: oneColleague({ in_hand: 0, answered_for: 0, to_review: 1, open_orders: 1 }), [`POST ${O}/people/30/hand-over`]: { data: { handed: 1, left: [] } } });
    await page.click('Hand over their work');
    assert.doesNotMatch(clean(page.text()), /Who has it from now on|Who answers for it from now on/);
    await page.fill('Who reviews from now on what they were to review', 'u1');
    await page.fill('What is done so far', 'Handed in');
    await page.click('Hand over');
    assert.deepEqual(sent(page), [['POST', `${O}/people/30/hand-over`, { reviews: 'u1', done: 'Handed in' }]]);
    page.close();
});

test('work that could not be handed over is told with its reason once the form has closed', async () => {
    const page = await open('/workforce/people/3', { [`${O}/colleagues/3`]: oneColleague({ in_hand: 0, answered_for: 0, to_review: 1, open_orders: 1 }), [`POST ${O}/people/30/hand-over`]: { data: { handed: 0, left: [{ order: { title: 'Count the shelves', title_ar: null }, why: [{ en: 'It is being reviewed.', ar: 'قيد المراجعة.' }] }] } } });
    await page.click('Hand over their work');
    await page.fill('Who reviews from now on what they were to review', 'u1');
    await page.fill('What is done so far', 'Handed in');
    await page.click('Hand over');
    assert.match(clean(page.text()), /This stayed[\s\S]*Count the shelves: It is being reviewed\./);
    page.close();
});

test('an employee that reviews others names who does so in its place when it retires, with or without work of its own', async () => {
    const page = await open('/workforce/employees/13', { [`${O}/deployments/13`]: whole(13, { open_orders: 0, in_hand: 0, may: ['retired'] }), [`POST ${O}/deployments/13/moves`]: whole(),
        [`${O}/deployments/13/moves`]: { data: { problems: ['somebody_has_to_review_in_its_place'], details: [], open_orders: 0, changes: [], needs: { held: true, handover: false } } } });
    await page.click('Retire');
    assert.doesNotMatch(clean(page.text()), /Who takes over its work/);
    await page.fill('Who takes its place', 'd12');
    await page.fill('Reason', 'Another role');
    await page.fire(page.all('button').findLast((piece) => clean(piece.text()) === 'Retire'), 'click');
    assert.deepEqual(sent(page), [['POST', `${O}/deployments/13/moves`, { lock_version: 5, reason: 'Another role', to: 'retired', successor_deployment_id: 12 }]]);
    page.close();
});

test('a department nobody leads is filled by its lead alone, and the rest of it goes back as it was', async () => {
    const page = await open('/workforce/organisation', { [`PUT ${O}/departments/2`]: { data: {} } });
    await press(page, /^Fill: /);
    assert.match(clean(page.text()), /Who leads Purchasing/);
    await page.fill('Led by', 'd12');
    await page.click('Fill');
    assert.deepEqual(sent(page), [['PUT', `${O}/departments/2`, { name_en: 'Purchasing', name_ar: 'المشتريات', parent_id: null, lead_deployment_id: 12, manager_user_id: 3, lock_version: 3 }]]);
    page.close();
});

test('taking somebody in chooses among those who reach the office already', async () => {
    const page = await open('/workforce/people', { [`POST ${O}/people`]: { data: {} } });
    await page.click('Take in a colleague');
    assert.match(page.text(), /nobody is invited/);
    await page.fill('Person', '5');
    await page.click('Take in');
    assert.deepEqual(sent(page), [['POST', `${O}/people`, { user_id: '5', part: 'member' }]]);
    page.close();
});

test('what is mine is accepted and declined in the office it belongs to', async () => {
    const page = await open('/workforce/my-work', { 'POST /workforce/offices/22/orders/31/answer': { data: {} }, [`POST ${O}/orders/32/accept`]: { data: {} } });
    assert.match(page.text(), /Gulf Harbour/);
    await press(page, /^Answer:/);
    await page.fill('Your answer', 'The European one');
    await page.click('Answer');
    await press(page, /^In your hands/);
    await press(page, /^Accept:/);
    assert.deepEqual(sent(page), [['POST', '/workforce/offices/22/orders/31/answer', { answer: 'The European one', seen: 4 }], ['POST', `${O}/orders/32/accept`, { seen: 4 }]]);
    page.close();
});

test('what waits for my review leads to the page of the work before anything else is offered', async () => {
    const groups = mine().data.groups;
    const order = { ...groups[2].orders[0], stage: 'in_review' };
    const page = await open('/workforce/my-work', { '/workforce/mine/orders': { data: { groups: [{ ...groups[1], total: 1, orders: [order] }] } }, [`${O}/orders/${order.id}`]: refusal(404), [`${O}/orders/${order.id}/runs`]: refusal(404) }, { pages: ['workforce.work.item'] });
    await press(page, /^Look at it:/);
    await page.until(() => page.where().path !== '/workforce/my-work');
    assert.match(page.where().fullPath, new RegExp(`/work/${order.id}`));
    page.close();
});

test('the page of a decision leads to the employee behind it, in its own office, and asks nothing where the workforce is closed', async () => {
    const fixture = (name) => JSON.parse(readFileSync(new URL(`../../../../../../tools/screens/fixtures/strategy/${name}.json`, import.meta.url)));
    const at = '/strategy/companies/7/decisions/1';
    const decision = (pages) => openPage('/strategy/decisions/1?entity=7', { answers: {
        '/auth/me': holderOf(['strategy.decision', ...pages]), '/strategy/center/companies': strategyCompanies(), [at]: fixture('decisions-one'), [`${at}/evidence`]: fixture('decisions-one-evidence'),
        '/strategy/companies/7/board-material': fixture('board-material'), '/strategy/companies/7/decisions/people': fixture('decisions-people'),
        '/workforce/mine/who-works-on': { data: [{ ...organisation().data.nodes[3], office: { id: 22, name: 'Gulf Harbour', name_ar: 'ميناء الخليج' } }] },
    } });
    const page = await decision(['workforce.employee']);
    assert.match(page.text(), /Layla/);
    const { query } = page.asked.find(({ path }) => path === '/workforce/mine/who-works-on');
    assert.deepEqual([query.get('kind'), query.get('which')], ['decision', '1']);
    page.close();
    const closed = await decision([]);
    assert.ok(!closed.asked.some(({ path }) => path.startsWith('/workforce/mine')));
    closed.close();
});

test('a task of the law leads to the employee that has it, to the work and to its result, and asks nothing where the workforce is closed', async () => {
    const waits = inbox([work({ key: 'task:1', id: 1 }), work({ key: 'task:4', id: 4, title: { en: 'Send the papers', ar: 'إرسال الأوراق' } })]);
    const behind = { data: [{ task: 4, who: { ...organisation().data.nodes[3] }, office_id: 22, work: { id: 44, title: null, title_ar: null, stage: 'completed', to: '/workforce/work/44', result: '/workforce/results/9' } }] };
    const legal = (pages, locale = 'en') => openPage('/legal/inbox', { locale, answers: {
        '/auth/me': holderOf(['legal.inbox', ...pages], { locale, permissions: ['legal.view'] }), '/legal/inbox': waits, '/legal/entities': legalEntities, '/legal/standing-tasks': roundList(), '/workforce/mine/work-behind': behind,
    } });
    const page = await legal(['workforce.employee', 'workforce.work.item', 'workforce.results.item']);
    assert.match(page.text(), /In the hands of the AI workforce[\s\S]*Layla[\s\S]*Send the papers[\s\S]*Open the result/);
    assert.deepEqual(page.asked.find(({ path }) => path.endsWith('work-behind')).query.getAll('tasks[]'), ['1', '4']);
    const ways = page.all('a').map((one) => String(one.props.href));
    assert.ok(ways.includes('/workforce/work/44?office=22') && ways.includes('/workforce/results/9?office=22'), String(ways));
    page.close();
    const closed = await legal([]);
    assert.ok(!closed.asked.some(({ path }) => path.startsWith('/workforce/')) && !/AI workforce/.test(closed.text()));
    closed.close();
});

test('every page stands in Arabic too', async () => {
    for (const path of ['organisation', 'employees', 'employees/13', 'people', 'people/3', 'my-work']) {
        const page = await open(`/workforce/${path}`, {}, { locale: 'ar' });
        assert.deepEqual(page.text().match(/workforce\.[\w.]+/g), null, path);
        assert.match(page.text(), /[\u0600-\u06FF]/, path);
        page.close();
    }
});

test('taking an employee to another company says before it is pressed that its work here ends, and names the shared employee beside it', async () => {
    for (const [locale, act, ends, both] of [['en', 'End its work here and move it to another company', /Its work in this office ends/, /a shared employee works in both/], ['ar', 'إنهاء عمله هنا ونقله إلى شركة أخرى', /ينتهي عمله في هذا المكتب/, /الموظف المشترك يعمل في كلتيهما/]]) {
        const page = await open('/workforce/employees/13', { [`${O}/deployments/13`]: whole(13, { may: ['retired'], state: 'active' }) }, { locale });
        await page.click(act);
        assert.match(clean(page.text()), ends);
        assert.match(clean(page.text()), both);
        page.close();
    }
});

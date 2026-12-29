/* Who is on the way to work, taking somebody in with three questions, and one version from its steps to its approval, as their readers meet them. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../../testing/openPage.mjs';
import { press } from '../../../testing/visit.mjs';
import { adviceForm, adviceKey } from '../../../testing/workforceQuality.mjs';
import { holderOf, workforceOffices } from '../../../testing/workforce.mjs';
import { BILAL, DANA, HERE, LATER, REEM, STUDIO_PAGES, TEMPLATE, employed, proposalOf, studioAnswers, studioRecord } from '../../../testing/workforceStudio.mjs';

const open = (path, more = {}, { pages = [...STUDIO_PAGES, 'workforce.skills', 'workforce.skill'], locale = 'en', ...held } = {}) => openPage(path, {
    locale, answers: { '/auth/me': holderOf(pages, { locale, ...held }), '/workforce/center/offices': workforceOffices(), '/analytics/metrics': { data: [], meta: {} }, ...studioAnswers(), ...more },
    // The list of the server is written once for the whole center, and this goes with it.
});
const sent = (page) => page.asked.filter(({ method, path }) => method !== 'GET' && path.startsWith('/workforce/')).map(({ method, path, body }) => [method, path.replace(HERE, ''), body]);
const buttons = (page) => page.all('button').map((piece) => piece.text());
const refused = (status, body) => () => new Response(JSON.stringify(body), { status, headers: { 'content-type': 'application/json' } });
/** The button of a form sends it: here nothing else does. */
const send = (page) => page.fire(page.all('form').at(-1), 'submit');
const stage = (key, employees) => ({ ...studioRecord('studio').stages.find((one) => one.key === key), count: employees.length, employees });
const says = (text, ...all) => all.forEach((one) => assert.match(text, one));

test('the studio tells who is on the way, what each waits for, who could help and why', async () => {
    const page = await open('/workforce/studio');
    says(page.text(), /Draft\s*2/, /In review\s*1/, /Reem/, /Bilal/, /Waits for your approval/, /Ready to be handed in for its tests/, /Name at least one duty\. 2 things are missing in all/, /Take in: Receivables Analyst/, /14 invoices are overdue/, /counted on Dec 22, 2026/, /3\.200/, /Law and tax\s+Nobody is named/);
    page.close();
});

test('an office where nobody is on the way says how to begin, and whoever may not write is offered nothing', async () => {
    const none = { ...studioRecord('studio'), stages: ['draft', 'testing', 'in_review', 'approved'].map((key) => stage(key, [])) };
    const page = await open('/workforce/studio', { [`${HERE}/studio`]: { data: none } });
    says(page.text(), /Nobody is being written\. Begin with a role/);
    page.close();

    const approver = await open('/workforce/studio', { [`${HERE}/studio`]: { data: { ...none, may: [], proposals: null } }, [`${HERE}/studio/approvers`]: { data: { ...studioRecord('approvers'), may: [] } } }, { permissions: ['workforce.view', 'workforce.appoint'] });
    assert.deepEqual(buttons(approver).filter((one) => /Take in|Change somebody|Name somebody/.test(one)), []);
    assert.doesNotMatch(approver.text(), /Who could help/);
    approver.close();
});

test('a studio that cannot be read says so and can be asked again', async () => {
    const page = await open('/workforce/studio', { [`${HERE}/studio`]: refused(500, { message: 'x' }) });
    assert.ok(buttons(page).some((one) => /again/i.test(one)));
    page.close();
});

test('an office that is off or paused says so above every page of the studio', async () => {
    for (const path of ['/workforce/studio', '/workforce/studio/new', `/workforce/studio/versions/${REEM}`, '/workforce/studio/templates']) {
        const off = await open(path, { '/workforce/center/offices': workforceOffices({ off: [21, 22, 30] }) });
        assert.match(off.text(), /off/i, path);
        assert.ok(!off.asked.some(({ path: at }) => at.startsWith(HERE)), `${path} asks nothing of an office that is off`);
        off.close();
        const paused = await open(path, { '/workforce/center/offices': workforceOffices({ paused: [21] }) });
        assert.match(paused.text(), /paused/i, path);
        paused.close();
    }
});

test('a version that is not there says so, and leads back', async () => {
    const page = await open('/workforce/studio/versions/999', { [`${HERE}/versions/999/builder`]: refused(404, { message: 'x' }) });
    says(page.text(), /There is no such version/, /belongs to another office/);
    page.close();
});

test('a proposal is put aside with a reason, and one is begun from it', async () => {
    const page = await open('/workforce/studio', { [`POST ${HERE}/studio/proposals/put-aside`]: { data: {} } });
    assert.ok(page.all('a').some((one) => /studio\/new\?.*from=role:receivables_analyst.*proposal=appoint/.test(decodeURIComponent(one.props.href ?? ''))), 'the way to begin carries the role and the proposal');
    await page.click('Put aside: Take in: Receivables Analyst');
    await page.fill('Why', 'We hired somebody');
    await page.click('Put aside');
    assert.deepEqual(sent(page), [['POST', '/studio/proposals/put-aside', { key: proposalOf().key, because: 'We hired somebody' }]]);
    page.close();
});

test('somebody at work is changed by a new version, which begins as the one in force is', async () => {
    const page = await open('/workforce/studio?change=12', { [`POST ${HERE}/deployments/12/versions`]: { data: { id: REEM } } });
    says(page.text(), /It goes on as it is until the new version is tested and approved/);
    await page.click('Write it');
    assert.deepEqual(sent(page), [['POST', '/deployments/12/versions', { lock_version: 4, terms: {} }]]);
    assert.match(page.text(), /Step|Name and look|Duties and goals/);
    page.close();
});

test('an advice to specialise begins the version without the skill it is weak at, and leads back', async () => {
    const terms = { skills: [{ key: 'sales', version: 1 }] };
    const page = await open(`/workforce/studio?change=12&advice=${adviceKey('hold')}`, {
        [`${HERE}/quality/advice/${adviceKey('hold')}`]: adviceForm('hold', { terms, without: 'stock' }, ['sales: 10 of 10 accepted the first time']),
        [`POST ${HERE}/deployments/12/versions`]: { data: { id: REEM } }, [`POST ${HERE}/quality/advice/carried-out`]: { data: { id: 7 } },
    });
    says(page.text(), /sales: 10 of 10 accepted the first time/);
    assert.doesNotMatch(page.all('div').findLast((one) => String(one.props['aria-modal']) === 'true').text(), /Bilal/, 'it is for the one it was worked out for, and nobody else is offered');
    await page.click('Write it');
    assert.deepEqual(sent(page), [['POST', '/deployments/12/versions', { lock_version: 4, terms }], ['POST', '/quality/advice/carried-out', { note: 'sealed-note' }]]);
    page.close();
});

test('an advice to share begins a shared employee out of the role', async () => {
    const page = await open(`/workforce/studio/new?from=role:chief_of_staff&kind=shared&advice=${adviceKey('share')}`, { [`${HERE}/quality/advice/${adviceKey('share')}`]: adviceForm('share', {}, ['The same role in 2 offices']) });
    says(page.text(), /What speaks for it/, /The same role in 2 offices/);
    assert.equal(page.asked.find(({ path }) => path.endsWith('/studio/beginning')).query.get('kind'), 'shared');
    page.close();
});

test('the first question offers roles by what the office lacks, and finds them by a word', async () => {
    const page = await open('/workforce/studio/new');
    says(page.text(), /Question 1 of 3/, /Whom do you need\?/, /Chief of Staff/, /Here already: Reem/, /Not there yet: Profile of the company/);
    await page.fill('Find a role', 'market');
    await new Promise((then) => { setTimeout(then, 600); }); // it asks once the typing stops
    says(page.text(), /Market Researcher/);
    assert.doesNotMatch(page.text(), /Chief of Staff/);
    await page.fill('From nothing', 'own');
    says(page.text(), /at least one duty and one skill/);
    page.close();
});

test('an assistant is taken in for one person, who is asked for at once', async () => {
    const page = await open('/workforce/studio/new');
    await page.click(page.all('button').map((one) => one.text()).find((one) => /^Personal Assistant/.test(one)));
    says(page.text(), /Whose assistant\?/);
    await page.fill('Person', '294');
    await page.click('Go on');
    assert.ok(page.asked.some(({ path, query }) => path === `${HERE}/studio/beginning` && query.get('role') === 'personal_assistant' && query.get('for_user_id') === '294'));
    page.close();
});

test('three answers make a draft, with what was proposed kept and what it will do said beside it', async () => {
    const page = await open('/workforce/studio/new?from=role:inventory_monitor&proposal=appoint:inventory_monitor', { [`POST ${HERE}/employees`]: { data: { open_version: { id: DANA } } } });
    says(page.text(), /Question 2 of 3/, /When you ask, it may do this/, /never sends, publishes, buys/, /It does not work before it was tested and approved/);
    await page.fill('Name (In English)', 'Yara');
    await page.fill('Name (In Arabic)', 'يارا');
    await send(page);
    says(page.text(), /Question 3 of 3/, /Yara/);
    assert.deepEqual(sent(page), [], 'nobody is made before the last answer');
    await page.fill('Who answers for it', '294');
    await send(page);
    const [[method, path, body]] = sent(page);
    assert.deepEqual([method, path, body.role, body.proposal, body.name_en, body.name_ar, body.place.responsible_user_id], ['POST', '/employees', 'inventory_monitor', 'appoint:inventory_monitor', 'Yara', 'يارا', 294]);
    page.close();
});

test('a version says what is missing, leads to its question, and saves only what was changed there', async () => {
    const page = await open(`/workforce/studio/versions/${DANA}`, { [`PUT ${HERE}/versions/${DANA}`]: { data: { lock_version: 9 } } });
    says(page.text(), /Before it is tested/, /Name at least one duty/, /Name at least one skill/);
    await page.click('Settle it: Name at least one duty.');
    says(page.text(), /What is it there for\?/, /one duty to a line/);
    await page.click('Add a duty');
    await page.fill('Duty 1', 'Keeps the diary');
    await send(page);
    const [[method, path, body]] = sent(page);
    assert.deepEqual([method, path, body.lock_version, Object.keys(body.terms), body.terms.duties.map(({ en }) => en)], ['PUT', `/versions/${DANA}`, studioRecord('bare').employee.lock_version, ['duties', 'goals'], ['Keeps the diary']]);
    says(page.text(), /What can it do, and what may it see\?/);
    page.close();
});

test('what somebody begins at is chosen by its name, and one who only answers begins at nothing', async () => {
    const page = await open(`/workforce/studio/versions/${REEM}?step=rhythm`, { [`PUT ${HERE}/versions/${REEM}`]: { data: { lock_version: 9 } } });
    says(page.text(), /Also when this happens/, /Several at once become one piece of work/, /A law changed/);
    await page.fill('The books of the day are read', true);
    await page.fill('How often', 'quarter');
    await page.fill('Day of the month', '5');
    await send(page);
    const [[, , body]] = sent(page);
    assert.deepEqual([body.terms.triggers, body.terms.schedules.map(({ every, on }) => [every, on])], [['sync_done'], [['quarter', 5]]]);
    page.close();

    const bare = await open(`/workforce/studio/versions/${DANA}?step=rhythm`);
    assert.doesNotMatch(bare.text(), /Also when this happens/);
    bare.close();
});

test('what somebody else saved meanwhile is shown beside what was written, and neither is lost', async () => {
    const theirs = studioRecord('bare');
    theirs.steps.find(({ key }) => key === 'duties').terms.duties = [{ en: 'Answers the phone', ar: null }];
    let saved = false;
    const page = await open(`/workforce/studio/versions/${DANA}?step=duties`, { [`${HERE}/versions/${DANA}/builder`]: () => ({ data: saved ? theirs : studioRecord('bare') }), [`PUT ${HERE}/versions/${DANA}`]: () => { saved = true; return refused(409, { message: 'Somebody else changed this.', problems: ['changed_meanwhile'] })(); } });
    await page.click('Add a duty');
    await page.fill('Duty 1', 'Keeps the diary');
    await send(page);
    says(page.text(), /Somebody else saved this meanwhile/, /Answers the phone/, /What you wrote still stands above/);
    assert.ok(['input', 'textarea'].flatMap((tag) => page.all(tag)).some((one) => [one.value, one.props.value].includes('Keeps the diary')));
    page.close();
});

test('one that is ready is handed in, and one in review is approved by what was read', async () => {
    const page = await open(`/workforce/studio/versions/${REEM}`, { [`POST ${HERE}/versions/${REEM}/moves`]: { data: {} } });
    says(page.text(), /Next: it is tested/);
    await page.click('Hand in for its tests');
    says(page.text(), /cannot be changed meanwhile/);
    page.close();

    const review = await open(`/workforce/studio/versions/${BILAL}`, { [`POST ${HERE}/versions/${BILAL}/approve`]: { data: {} } });
    says(review.text(), /Next: it is approved/, /It is written in no longer/);
    assert.deepEqual(buttons(review).filter((one) => one === 'Change'), [], 'nothing in it can be changed');
    await review.click('Approve');
    await press(review, 'Approve');
    const [[, path, body]] = sent(review);
    assert.deepEqual([path, body.digest], [`/versions/${BILAL}/approve`, studioRecord('reviewed').version.digest]);
    review.close();
});

test('one that was never tested leads to its tests, and one that was refused is written anew', async () => {
    const reviewed = studioRecord('reviewed');
    const at = `${HERE}/versions/${BILAL}/builder`;
    const untested = { [at]: { data: { ...reviewed, next: { ...reviewed.next, in_the_way: [{ code: 'not_tested', en: 'It was not tested yet.', ar: 'لم يُختبر بعد.' }] } } } };
    const waits = await open(`/workforce/studio/versions/${BILAL}`, untested, { pages: [...STUDIO_PAGES, 'workforce.academyEmployee'] });
    assert.equal(waits.all('a').find((one) => String(one.props.href).includes('/academy/'))?.props.href, `/workforce/academy/employees/${reviewed.employee.id}`);
    says(waits.text(), /Open its tests/);
    waits.close();
    const closed = await open(`/workforce/studio/versions/${BILAL}`, untested);
    assert.doesNotMatch(closed.text(), /Open its tests/, 'nobody is led to a page they cannot open');
    closed.close();

    const refused = { ...reviewed, next: null, version: { ...reviewed.version, state: 'refused', may: ['next_version'] } };
    const page = await open(`/workforce/studio/versions/${BILAL}`, { [at]: { data: refused }, [`POST ${HERE}/deployments/${reviewed.employee.id}/versions`]: { data: { id: 77 } }, [`${HERE}/versions/77/builder`]: { data: reviewed }, [`${HERE}/versions/77/preview`]: { data: studioRecord('preview') } });
    await page.click('Write a new version');
    await press(page, 'Write a new version');
    assert.deepEqual(sent(page).map(([method, path]) => [method, path]), [['POST', `/deployments/${reviewed.employee.id}/versions`]]);
    page.close();
});

test('whoever may not approve is told who may', async () => {
    const reviewed = studioRecord('reviewed');
    const page = await open(`/workforce/studio/versions/${BILAL}`, { [`${HERE}/versions/${BILAL}/builder`]: { data: { ...reviewed, next: { ...reviewed.next, you_may: false }, version: { ...reviewed.version, may: [] } } } });
    says(page.text(), /This is done by whoever has the permission/);
    assert.deepEqual(buttons(page).filter((one) => /^(Approve|Refuse)$/.test(one)), []);
    page.close();
});

test('the preview says act by act what it may do, what never happens and what it sees', async () => {
    const page = await open(`/workforce/studio/versions/${REEM}/preview`);
    says(page.text(), /What Reem may do/, /Act by act/, /Read records/, /3 acts it may not do/, /What never happens/, /Financial analysis/, /No budget: nothing is paid for its work/);
    page.close();
});

test('two versions are compared step by step, and a first one stands beside nothing', async () => {
    const page = await open(`/workforce/studio/versions/${LATER}/compare`);
    says(page.text(), /Version 2 beside version 1/, /tested and approved anew/, /Added: New duty/, /Taken away: Prepare the financial statements as a draft/, /Taken away: Profitability/, /History/, /Its work was right for a quarter/);
    page.close();

    const first = await open(`/workforce/studio/versions/${REEM}/compare`);
    says(first.text(), /The first version/);
    assert.doesNotMatch(first.text(), /Added:|Needs new tests/);
    first.close();
});

test('templates are offered, closed ones apart, and one is changed step by step without its place, money or people', async () => {
    const page = await open('/workforce/studio/templates');
    says(page.text(), /Careful analyst/, /Finance, Version 1/);
    page.close();

    const one = await open(`/workforce/studio/templates/${TEMPLATE}`, { [`PUT ${HERE}/studio/templates/${TEMPLATE}`]: { data: {} } });
    says(one.text(), /Made for/, /Compare a period with the one before/, /Whoever began from an earlier one keeps what they have/);
    await one.click('Change: Budget and model');
    assert.doesNotMatch(one.text(), /May its work cost money\?/);
    await one.click('All steps');
    await one.click('Change: Made for');
    assert.doesNotMatch(one.text(), /Who answers for it/);
    one.close();
});

test('Arabic says all of it in Arabic', async () => {
    const mayBeLatin = /KWD|USD|English|TR|Omar Nasser|Huda Salem|Test reader/g;
    for (const [path, said] of [['/workforce/studio', /في الطريق إلى العمل/], ['/workforce/studio/new', /من الذي تحتاج إليه/], ['/workforce/studio/new?from=role:inventory_monitor', /السؤال 2 من 3/], [`/workforce/studio/versions/${DANA}`, /قبل أن يُختبر/], [`/workforce/studio/versions/${REEM}?step=skills`, /ماذا يستطيع وماذا يرى/], [`/workforce/studio/versions/${REEM}?step=rhythm`, /متى يعمل/], [`/workforce/studio/versions/${REEM}/preview`, /ما لا يحدث أبداً/], ['/workforce/studio/templates', /القوالب/]]) {
        const page = await open(path, { [`${HERE}/employees`]: { data: [employed(12, 'مريم', 'مريم')] } }, { locale: 'ar' });
        assert.match(page.text(), said, path);
        assert.deepEqual(page.text().replace(mayBeLatin, '').match(/[A-Za-z_]{3,}/g), null, path);
        page.close();
    }
});

test('the page asks for a name and a place while nothing is in force, whatever number the version has', async () => {
    const later = (state) => {
        const one = studioRecord('bare');
        return { [`${HERE}/versions/${DANA}/builder`]: { data: { ...one, version: { ...one.version, number: 2 }, employee: { ...one.employee, state } } } };
    };
    const begun = await open(`/workforce/studio/versions/${DANA}?step=where`, later('draft'));
    says(begun.text(), /Department/, /Who answers for it/, /Who reviews/);
    begun.close();
    const whole = await open(`/workforce/studio/versions/${DANA}`, later('draft'));
    says(whole.text(), /Name and look/);
    assert.doesNotMatch(whole.text(), /present version stays in force/);
    whole.close();

    const atWork = await open(`/workforce/studio/versions/${DANA}`, later('active'));
    says(atWork.text(), /present version stays in force/);
    assert.doesNotMatch(atWork.text(), /Name and look/);
    atWork.close();
    const place = await open(`/workforce/studio/versions/${DANA}?step=where`, later('active'));
    assert.doesNotMatch(place.text(), /Who answers for it/);
    place.close();
});

test('a preview tells the budget with the terms, and that what was spent is not for this reader', async () => {
    const preview = studioRecord('preview');
    const costs = { ...preview.costs, shown: false, budget: { run: null, day: null, month: '40', currency: 'USD' }, paid_skills: [{ key: 'market_research', name: 'Market research', name_ar: 'أبحاث السوق', so_far: null }] };
    const page = await open(`/workforce/studio/versions/${REEM}/preview`, { [`${HERE}/versions/${REEM}/preview`]: { data: { ...preview, costs } } });
    says(page.text(), /40 USD/, /may not see what was spent/);
    page.close();
});

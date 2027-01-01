/* What waits for an approval, one request, what employees may do, what rests, and the trail, as their readers meet them. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { byLevel, whyNotOf, stepsOf } from '../../../lib/workforce/gov.js';
import { openPage } from '../../../testing/openPage.mjs';
import { lesson } from '../../../testing/workforceAcademy.mjs';
import { holderOf, workforceOffices } from '../../../testing/workforce.mjs';
import { GOV_PAGES, LINES, approvals, emergency, everything, foreseen, govAnswers, governance, grantOf, policyOf, holdOf, planRequest, trail, versionRequest, workRequest } from '../../../testing/workforceGov.mjs';

const open = (path, over = {}, { locale = 'en', ...held } = {}) => openPage(path, {
    locale, answers: { '/auth/me': holderOf([...GOV_PAGES, 'workforce.work.item', 'workforce.lesson', 'legal.approvals'], { locale, ...held }), '/workforce/center/offices': workforceOffices(), ...govAnswers(over) },
});
const sent = (page) => page.asked.filter(({ method, path }) => method !== 'GET' && path.startsWith('/workforce/')).map(({ method, path, body }) => [method, path.replace('/workforce/', ''), body]);
const told = (page) => page.all('button').map((piece) => piece.text());
const says = (page, ...all) => all.forEach((one) => assert.match(page.text(), one));
const saysNot = (page, ...all) => all.forEach((one) => assert.doesNotMatch(page.text(), one));
const refused = (status, code, en) => () => new Response(JSON.stringify({ message: 'Nothing was changed.', details: [{ code, en, ar: en }] }), { status });

test('what waits for the reader stands apart, and every other request says why it is not theirs', async () => {
    const page = await open('/workforce/approvals');
    const text = page.text();
    const [mine, others] = [text.indexOf('Waits for you'), text.indexOf('All other requests')];
    assert.ok(mine >= 0 && mine < text.indexOf('Nura Salem, version 3') && text.indexOf('Nura Salem, version 3') < others && others < text.indexOf('More permissions for Omar'));
    says(page, /You prepared this yourself, so somebody else decides it\./, /Deciding it takes the permission “Set budgets of the workforce”/, /Approve a filing/);
    saysNot(page, /workforce\.|legal\.filing/);
    page.close();
});

test('whatever waits for the reader can be reached from the head of the page, however much it is', async () => {
    const [one] = approvals()({ query: new URLSearchParams('for=me') }).data;
    const page = await open('/workforce/approvals', { '/approvals': approvals(Array.from({ length: 9 }, (_, at) => ({ ...one, id: 700 + at, title: `Request ${at + 1}`, title_ar: `طلب ${at + 1}` }))) });
    // What waits stands open and once: the first with its act, four after it, and the list under them opens on the rest before it shows every request.
    assert.match(page.text(), /The rest of what waits for you\s*4/);
    for (let at = 1; at <= 9; at += 1) assert.equal(page.text().split(`Request ${at}`).length - 1, 1, `Request ${at} is told once`);
    page.close();
});

test('the older centers stand in the same list and lead to their own pages', async () => {
    const page = await open('/workforce/approvals?of=law');
    assert.ok(page.all('a').some((one) => one.props.href?.startsWith('/legal/approvals?request=11')));
    says(page, /Approve a filing/);
    saysNot(page, /The whole office/);
    page.close();
});

test('a list with nothing in it, a choice that meets nothing and a refusal are three different sentences', async () => {
    const empty = await open('/workforce/approvals', { '/approvals': approvals([]) });
    says(empty, /Nothing here waits for you/, /Nothing else was asked in this office/);
    // One piece says it: there is nothing to count and nothing to narrow. A choice that finds nothing keeps its boxes.
    saysNot(empty, /All other requests/, /Every center/);
    empty.close();
    const narrowed = await open('/workforce/approvals?status=expired');
    says(narrowed, /All other requests/, /Every center/);
    says(narrowed, /No request matches this choice/);
    narrowed.close();
    const closed = await open('/workforce/approvals', { '/approvals': () => new Response(JSON.stringify({ message: 'This action is unauthorized.' }), { status: 403 }) });
    saysNot(closed, /Nothing here waits for you/);
    closed.close();
});

test('the print of the words that are asked about is no version to read', async () => {
    const page = await open('/workforce/approvals/7', { '/approvals/7': versionRequest({ version: 'fa82518854872bd2' }) });
    saysNot(page, /fa82518854872bd2/);
    page.close();
});

test('a version is shown with what it changes, its test, its budget, who asks, who may decide and until when', async () => {
    const page = await open('/workforce/approvals/7');
    says(page, /What changes against version 2/, /From Level 2 to Level 3/, /Added: View reports/, /Taken away: View orders/, /40\.00\s*USD/, /Passed/, /Cash outlook/, /Sami Hadi/, /permissions “Appoint employees”, “Govern the workforce”/, /second person/, /Huda Nasser/, /Can be decided until/, /It waits for you/);
    assert.deepEqual(told(page).filter((one) => ['Approve', 'Turn down', 'Withdraw'].includes(one)), ['Approve', 'Turn down']);
    page.close();
});

test('an approval goes out with the fingerprint of what was read, a refusal only with a reason', async () => {
    const page = await open('/workforce/approvals/7', { 'POST /approvals/7/approve': versionRequest({ status: 'approved' }), 'POST /approvals/7/refuse': versionRequest({ status: 'rejected' }) });
    await page.click('Approve');
    await page.click('Approve');
    assert.deepEqual(sent(page), [['POST', 'offices/21/approvals/7/approve', { digest: 'a'.repeat(64), note: null }]]);
    await page.click('Turn down');
    await page.click('Turn down');
    assert.equal(sent(page).length, 1);
    await page.fill('Reason', 'Too much for a first month.');
    await page.click('Turn down');
    assert.deepEqual(sent(page)[1], ['POST', 'offices/21/approvals/7/refuse', { digest: 'a'.repeat(64), note: 'Too much for a first month.' }]);
    page.close();
});

test('what changed since it was read is not approved: it says so and reads again', async () => {
    const page = await open('/workforce/approvals/7', { 'POST /approvals/7/approve': refused(409, 'it_changed', 'It changed since you read it.') });
    const reads = () => page.asked.filter(({ method, path }) => method === 'GET' && path === '/workforce/offices/21/approvals/7').length;
    const before = reads();
    await page.click('Approve');
    await page.click('Approve');
    says(page, /It changed since you read it/);
    assert.ok(reads() > before);
    page.close();
});

test('whoever may not decide is told why where the button would be, and what fails its test cannot be approved', async () => {
    const own = await open('/workforce/approvals/9');
    says(own, /You prepared this yourself/, /Nobody can approve it now/, /The comparison of the three rivals/);
    assert.ok(told(own).includes('Withdraw') && !told(own).includes('Approve'));
    own.close();

    const failed = await open('/workforce/approvals/7', { '/approvals/7': versionRequest({ may: ['refuse'], in_the_way: [{ code: 'not_tested', en: 'Its test did not pass.', ar: 'لم يجتز اختباره.' }] }, { test: { passed: false, covers: [], at: '2026-12-20T10:00:00Z', why: { en: 'One case went wrong.', ar: 'أخفقت حالة واحدة.' } } }) });
    says(failed, /Its test did not pass/, /Not passed/, /One case went wrong/);
    assert.ok(told(failed).includes('Turn down') && !told(failed).includes('Approve'));
    failed.close();
});

test('the plan of a project says whom each part is given to and when it changed', async () => {
    const page = await open('/workforce/approvals/8', { '/approvals/8': planRequest({}, { is_the_same: false }) });
    says(page, /Who each part is given to\s+Results of the month\s+Omar Adel\s+What is owed\s+Nobody yet/, /The work has changed since this was asked/);
    page.close();

    const result = await open('/workforce/approvals/8', { '/approvals/8': planRequest({}, { kind: 'project_result' }) });
    says(result, /Who each part is from\s+Results of the month\s+Omar/);
    result.close();
});

test('work shows its limits, its risk, what it may read and what it cost, and says when it moved', async () => {
    const page = await open('/workforce/approvals/8', { '/approvals/8': workRequest({}, { is_the_same: false }) });
    says(page, /Open a task/, /Public pages/, /2\.50\s*USD/, /The work has changed since this was asked/, /Open the task with its sources/);
    assert.ok(page.all('a').some((one) => one.props.href?.startsWith('/workforce/work/39')));
    page.close();
});

test('a request of the legal center is answered there, and an old one says who decided it and what', async () => {
    const law = await open('/workforce/approvals/11');
    says(law, /belongs to the legal center/, /Open it in the legal center/, /“Approve filings”/);
    assert.ok(!told(law).some((one) => ['Approve', 'Turn down'].includes(one)));
    law.close();
    const done = await open('/workforce/approvals/7', { '/approvals/7': versionRequest({ ...LINES.done, id: 7, answer: 'Well prepared.' }) });
    says(done, /Approved/, /Huda Nasser/, /Well prepared/);
    saysNot(done, /It waits for you/, /Can be decided until/);
    done.close();
});

test('levels say what is done when asked and what is begun by itself, and what nobody ever does', async () => {
    const page = await open('/workforce/governance');
    says(page, /Takes part/, /Omar Adel/, /Never begun without being asked: Open a meeting/, /Write in Odoo/, /Only with an approval/, /Department: Marketing/, /Data: Restricted/, /Waits for an answer|asked/);
    page.close();
    const [read, meet] = [{ key: 'read', from: 1, by_itself_from: 2 }, { key: 'meet', from: 2, by_itself_from: null }];
    assert.deepEqual([1, 2].map((level) => byLevel([read, meet], level)), [{ asked: [read], itself: [] }, { asked: [meet], itself: [read] }]);
    const lead = { key: 'lead', from: 4, by_itself_from: 4 };
    assert.deepEqual(stepsOf([meet, read, lead]), [{ from: 4, itself: 4, acts: [lead] }, { from: 1, itself: 2, acts: [read] }, { from: 2, itself: null, acts: [meet] }]);
});

test('an act a rule narrows says so on its step, and what only a part of the office is kept from is not said to be forbidden to all', async () => {
    const page = await open('/workforce/governance');
    says(page, /Open a task, Only with an approval/, /Read figures, Forbidden in part/, /What no AI employee ever does/, /Rules that ended/);
    page.close();
    const plain = await open('/workforce/governance', { '/governance': governance({ policies: [], policies_before: [], grants: [] }) });
    says(plain, /no rules of its own/, /Nothing is lent now/, /Add a rule/, /Ask for permissions/);
    saysNot(plain, /Forbidden/);
    plain.close();
});

test('a rule is set with what the server offers, and ended with a reason', async () => {
    const page = await open('/workforce/governance', { 'POST /governance/policies': { data: {} }, 'POST /governance/policies/1/end': { data: {} } });
    await page.click('Add a rule');
    await page.fill('What it is about', 'spend');
    await page.fill('What holds', 'forbid');
    await page.fill('Reason', 'No money this month.');
    await page.click('Add the rule');
    const [[method, path, { act, rule, because, department }]] = sent(page);
    assert.deepEqual([method, path, act, rule, because, department], ['POST', 'offices/21/governance/policies', 'spend', 'forbid', 'No money this month.', undefined]);
    await page.click('End: Open a task');
    await page.click('End the rule');
    assert.equal(sent(page).length, 1);
    await page.fill('Reason', 'It is over.');
    await page.click('End the rule');
    assert.deepEqual(sent(page)[1], ['POST', 'offices/21/governance/policies/1/end', { why: 'It is over.' }]);
    page.close();
});

test('a rule and a loan say for which brand, activity and data they hold, and a brand that is not open is not named', async () => {
    const about = governance({
        policies: [policyOf(1, 'open_task', 'forbid', { brand: { id: 6, name: 'Invented Care', name_ar: null }, activity: { key: 'retail', name: 'Retail', name_ar: 'التجزئة' } }), policyOf(2, 'make_report', 'forbid', { brand: { id: 7, name: null, name_ar: null } })],
        grants: [grantOf(2, 'in_force', { fields: [{ key: 'numbers', name: 'Quantities and shares', name_ar: 'الكميات والنسب' }] })],
    });
    const page = await open('/workforce/governance', { '/governance': about, 'POST /governance/policies': { data: {} } });
    says(page, /Brand: .?Invented Care/, /Activity: Retail/, /A brand that is not open to you/, /Only this data: Quantities and shares/);
    await page.click('Add a rule');
    await page.fill('What it is about', 'open_task');
    await page.fill('What holds', 'approve');
    await page.fill('Brand', '6');
    await page.fill('Reason', 'A yes comes first.');
    await page.click('Add the rule');
    const [[, , { brand, activity }]] = sent(page);
    assert.deepEqual([brand, activity], [6, undefined]);
    page.close();
});

test('lent permissions say what for, until when and by whom, and are taken back with a reason', async () => {
    const page = await open('/workforce/governance', { 'POST /governance/grants/2/take-back': { data: {} } });
    says(page, /View reports/, /The comparison of the three rivals/, /Given by Huda Nasser/, /Until/, /Lent before/);
    await page.click('Take back: Omar Adel');
    await page.fill('Reason', 'The work is over.');
    await page.click('Take back');
    assert.deepEqual(sent(page), [['POST', 'offices/21/governance/grants/2/take-back', { why: 'The work is over.' }]]);
    page.close();
    const reader = await open('/workforce/governance', { '/governance': governance({ policies: [], policies_before: [], grants: [grantOf(2, 'in_force')], may: [] }) });
    says(reader, /no rules of its own/);
    assert.ok(!told(reader).some((one) => ['Add a rule', 'Ask for permissions', 'Take back'].includes(one)));
    reader.close();
});

test('what was asked for and what is at rest are never told as one', async () => {
    const page = await open('/workforce/emergency', { '/emergency': emergency({ standing: [holdOf(5, 'department', 'stopping', { about: { id: 4, name: 'Marketing', name_ar: 'التسويق', to: null } }), holdOf(6, 'budget', 'rests')] }) });
    says(page, /Asked for, not at rest yet/, /At rest, confirmed/, /2 pieces of work have not ended their step yet/, /0\.35\s*USD/, /Confirmed/, /What rested before/);
    page.close();
    const nothing = await open('/workforce/emergency', { '/emergency': emergency({ standing: [], before: [] }) });
    says(nothing, /Nothing rests/);
    nothing.close();
});

test('stopping an office says first what it does, and every warning is confirmed', async () => {
    const page = await open('/workforce/emergency', { 'POST /emergency': { data: holdOf(9, 'office', 'stopping') } });
    await page.click('Stop the office');
    says(page, /The legal officer would stand still/, /already is billed/, /0\.35\s*USD/, /Law, strategy, finance/);
    await page.fill('Reason', 'The figures are wrong.');
    await page.click('Stop');
    assert.equal(sent(page).length, 0);
    const box = page.all('input').find((one) => one.props.type === 'checkbox');
    assert.ok(box);
    await page.fill('The legal officer would stand still', true);
    await page.click('Stop');
    assert.deepEqual(sent(page), [['POST', 'offices/21/emergency', { scope: 'office', kind: 'stop', why: 'The figures are wrong.', confirmed: ['the_law_is_followed_up_by_nobody'] }]]);
    page.close();
});

test('what a stop would do is asked as a stop, so a paused office can be stopped', async () => {
    const page = await open('/workforce/emergency', { '/emergency': emergency({ standing: [holdOf(5, 'office', 'rests')] }), 'POST /emergency': { data: holdOf(9, 'office', 'stopping') } });
    await page.click('Stop the office');
    const { query } = page.asked.find(({ path }) => path.endsWith('/emergency/foreseen'));
    assert.deepEqual([query.get('scope'), query.get('kind')], ['office', 'stop']);
    page.close();
});

test('an employee is chosen by name, and what rests already is not offered again', async () => {
    const page = await open('/workforce/emergency', { '/emergency/foreseen': foreseen({ warnings: [] }), 'POST /emergency': { data: holdOf(9, 'employee', 'rests') } });
    await page.click('Choose an employee');
    assert.ok(!page.asked.some(({ path }) => path.endsWith('/emergency/foreseen')));
    await page.fill('What is put to rest', '14');
    await page.fill('Reason', 'Its sources are old.');
    await page.click('Pause');
    assert.deepEqual(sent(page), [['POST', 'offices/21/emergency', { scope: 'employee', target: 14, kind: 'pause', why: 'Its sources are old.', confirmed: [] }]]);
    await page.click('Choose a department');
    assert.doesNotMatch(page.all('select').map((one) => one.text()).join(' '), /Marketing/);
    page.close();
});

test('everything is stopped and lifted for every office at once, by whoever reaches them all', async () => {
    const over = holdOf(12, 'everything', 'rests', { lifting_takes_a_reason: true });
    const free = await open('/workforce/emergency', { '/emergency': emergency({ may: [] }) });
    assert.ok(told(free).includes('Stop every office'));
    free.close();

    const page = await open('/workforce/emergency', { '/emergency': emergency({ standing: [{ ...over, may: [] }], may: [], switches: [] }), center: everything({ standing: [over] }), 'POST center/12/lift': { data: {} } });
    assert.ok(!told(page).includes('Stop every office'));
    await page.click('Let it go on: Everything');
    await page.fill('Why it may go on', 'It was looked into.');
    await page.click('Let it go on');
    assert.deepEqual(sent(page), [['POST', 'center/emergency/12/lift', { why: 'It was looked into.' }]]);
    page.close();
    const other = await open('/workforce/emergency', { '/emergency': emergency({ everywhere: false }) });
    saysNot(other, /Stop every office/);
    assert.ok(!other.asked.some(({ path }) => path === '/workforce/center/emergency'));
    other.close();
});

test('a switch is turned with a reason, and research not without knowing what is missed', async () => {
    const page = await open('/workforce/emergency', { 'PUT /emergency/switches': { data: {} } });
    await page.click('Turn off: Rosalie Trading');
    await page.fill('Reason', 'It asked too much.');
    await page.click('Turn off');
    assert.equal(sent(page).length, 0);
    await page.fill('Changes of the law', true);
    await page.click('Turn off');
    assert.deepEqual(sent(page), [['PUT', 'offices/21/emergency/switches', { what: 'research_company', id: 7, on: false, why: 'It asked too much.', confirmed: ['the_law_is_not_read_meanwhile'] }]]);
    page.close();
});

test('the trail tells who did what and what changed in words, one it does not know as well', async () => {
    const page = await open('/workforce/trail');
    says(page, /Huda Nasser/, /The platform/, /Pause or stop/, /Rule: Only with an approval/, /Permissions: View reports, View orders/, /from On to Paused/i, /Another act/);
    saysNot(page, /WorkforceHold|workforce\.|something\.new|\[\]/);
    page.close();
    const narrowed = await open('/workforce/trail?person=6&from=2026-12-01', {});
    assert.ok(narrowed.asked.some(({ path, query }) => path.endsWith('/trail') && query.get('person') === '6' && query.get('from') === '2026-12-01'));
    narrowed.close();
});

test('a trail of a few entries has no search over it, and a longer one keeps the acts of whoever is pressed', async () => {
    const few = await open('/workforce/trail');
    saysNot(few, /Everybody/);
    few.close();
    const long = await open('/workforce/trail', { '/trail': trail({ total: 90, last_page: 2 }) });
    says(long, /5 of them drawn here/, /Everybody/);
    await long.click('Huda Nasser');
    assert.ok(long.asked.some(({ path, query }) => path.endsWith('/trail') && query.get('person') === '6'));
    long.close();
});

test('every page speaks Arabic', async () => {
    for (const [path, words] of [
        ['/workforce/approvals', [/بانتظار قرارك/, /نورة سالم، الإصدار 3/, /أعددت هذا بنفسك/]], ['/workforce/approvals/7', [/ما يتغيّر عن الإصدار/, /عرض التقارير/, /يحتاج إلى شخص ثانٍ/]], ['/workforce/approvals/9', [/لا أحد يمكنه اعتماده الآن/]],
        ['/workforce/governance', [/يشارك/, /باعتماد فقط/, /القسم: التسويق/]], ['/workforce/emergency', [/المتوقف الآن/, /عملان لم يُنهيا/, /إيقاف كل المكاتب/]], ['/workforce/trail', [/ما حدث/, /إيقاف/, /قسم/]],
    ]) {
        const page = await open(path, {}, { locale: 'ar' });
        says(page, ...words);
        saysNot(page, /workforce\.(gov|parts)\./, /The whole office|Department:|Reason/);
        page.close();
    }
});

test('why a reader may not is what the server said, or the permission it takes', () => {
    const t = (key, values) => `${key}:${values?.permission ?? ''}`;
    assert.equal(whyNotOf({ status: 'pending', why_not_yours: { en: 'Because.', ar: 'لأن.' }, takes: null }, t, 'en'), 'Because.');
    assert.match(whyNotOf({ status: 'pending', why_not_yours: null, waits_for_you: false, takes: { name: 'Govern', name_ar: 'حوكمة' } }, t, 'en'), /Govern/);
});

test('a request to adopt a lesson brings the whole lesson, whether it changed since, and the way to it', async () => {
    const asked = (same) => workRequest({ operation: { key: 'workforce.lesson.adopt', name: 'Adopt a lesson', name_ar: 'اعتماد درس' } }, { kind: 'lesson', ...lesson('proposed', { title: 'Before the season' }).data, is_the_same: same });
    const page = await open('/workforce/approvals/8', { '/approvals/8': asked(true) });
    says(page, /طلب ضعف كمية الصابون/, /1,?200/, /950\.5/, /Did the advice cause it\?/, /Open the lesson/);
    saysNot(page, /has changed since/);
    page.close();
    const moved = await open('/workforce/approvals/8', { '/approvals/8': asked(false) });
    says(moved, /The lesson has changed since this was asked/);
    moved.close();
});

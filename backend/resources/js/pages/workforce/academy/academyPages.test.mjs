/* The pages of the academy: who may do what because they showed it, a test item by item, papers, exercises, remarks and lessons, in both languages. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { adviceForm, adviceKey } from '../../../testing/workforceQuality.mjs';
import { openPage } from '../../../testing/openPage.mjs';
import { holderOf, workforceOffices } from '../../../testing/workforce.mjs';
import * as its from '../../../testing/workforceAcademy.mjs';
import { workQuality } from '../../../testing/workforceQuality.mjs';
import { orderIn, result } from '../../../testing/workforceWork.mjs';

const HERE = '/workforce/offices/21';
const PAGES = ['academy', 'academyEmployee', 'trial', 'materials', 'material', 'exercises', 'feedback', 'lessons', 'lesson', 'staff', 'staff.item', 'work', 'work.item', 'results', 'results.item', 'memory', 'memoryItem', 'approvals', 'approvals.one'].map((id) => `workforce.${id}`);
const refused = (status, message = 'Not here.') => () => new Response(JSON.stringify({ message, details: [{ en: message, ar: message }] }), { status });
const SHARED = { [`${HERE}/academy/choices`]: its.choices(), [`${HERE}/departments`]: its.departments(), [`${HERE}/academy`]: its.overview() };
const open = (path, answers = {}, { locale = 'en', offices = workforceOffices(), ...held } = {}) => openPage(path, {
    // Until the list of the server is written again and names them.
    locale,
    answers: { '/auth/me': holderOf(PAGES, { locale, ...held }), '/workforce/center/offices': offices, ...SHARED, ...answers },
});
const read = (page) => (page.all('main').map((piece) => piece.text()).join(' ') || page.text()).replace(/[\u2060\u2066-\u2069]/g, '').replace(/\s+/g, ' ');
const told = (page) => page.all('button').map((piece) => piece.text().trim());
const leads = (page, to) => page.all('a').some((link) => [link.props.href, link.props.to].includes(to));
const sent = (page) => page.asked.filter(({ method, path }) => method !== 'GET' && path.startsWith('/workforce/')).map(({ method, path, body }) => [method, path.replace(HERE, ''), body]);
const submit = (page) => page.fire(page.all('form').at(-1), 'submit');
const all = (page, ...said) => said.forEach((one) => assert.match(read(page), one));

test('the pages under the title of the academy have no way back to that same title, and a record of one has', async () => {
    const list = await open('/workforce/academy/exercises', { [`${HERE}/academy/exercises`]: its.exercises(), [`${HERE}/academy/curricula`]: its.curricula() });
    assert.equal(list.all('nav').some((one) => one.props.class === 'trail'), false);
    list.close();
    const one = await open('/workforce/academy/employees/12', { [`${HERE}/academy/employees/12`]: its.employee(), [`${HERE}/academy/trials`]: its.trials() });
    assert.equal(one.all('nav').some((nav) => nav.props.class === 'trail'), true);
    one.close();
});

test('the academy says of each employee what it may do because it passed, what not yet, and who was never tested', async () => {
    const page = await open('/workforce/academy');
    all(page, /Nour.*Passed in part/, /Financial analysis/, /Never tested.*Hessa/, /Jan 8, 2027/, /Salem/);
    assert.equal(leads(page, '/workforce/academy/employees/12'), true);
    assert.doesNotMatch(read(page), /point|badge|streak|level|score/i);
    page.close();

    const none = await open('/workforce/academy', { [`${HERE}/academy`]: { ...its.overview(), data: [] } });
    assert.doesNotMatch(read(none), /Nour/);
    none.close();
    const failed = await open('/workforce/academy', { [`${HERE}/academy`]: refused(500, 'Down.') });
    assert.equal(told(failed).includes('Try again'), true);
    failed.close();
});

test('what an employee may do is told of the test that counts, with a later one that was not run beside it', async () => {
    const [first, ...rest] = its.overview().data;
    const row = { ...first, trial: its.trialRow('not_run', { id: 9 }), holds: its.holdsOf(its.trialRow('passed_in_part')) };
    const page = await open('/workforce/academy', { [`${HERE}/academy`]: { ...its.overview(), data: [row, ...rest] } });
    all(page, /Nour.*Passed in part/, /Financial analysis/, /Last test: Not tested/);
    page.close();
});

test('an employee is tested on this version, or on chosen exercises only, and its tests stand under it', async () => {
    const page = await open('/workforce/academy/employees/12', { [`${HERE}/academy/employees/12`]: its.employee(), [`${HERE}/academy/trials`]: its.trials(), [`POST ${HERE}/academy/employees/12/trials`]: { data: its.trialRow('running') }, [`${HERE}/academy/trials/5`]: its.trial('running') });
    all(page, /Financial analysis/, /Profitability/, /How did the company do last month\?/, /Before the season/, /Ask for the sales of another company/);
    const [button] = told(page).filter((one) => /^Test/.test(one));
    await page.click(button);
    if (sent(page).length === 0) await page.click(told(page).filter((one) => /^Test/.test(one)).at(-1));
    assert.deepEqual(sent(page)[0].slice(0, 2), ['POST', '/academy/employees/12/trials']);
    page.close();

    const never = await open('/workforce/academy/employees/12', { [`${HERE}/academy/employees/12`]: its.neverTested(), [`${HERE}/academy/trials`]: its.trials([]) });
    all(never, /It has not been tested yet/);
    never.close();
});

test('an advice to train opens with what speaks for it, and the test that is begun leads back to it', async () => {
    const advice = `${HERE}/quality/advice/${adviceKey('train')}`;
    const page = await open(`/workforce/academy/employees/12?advice=${adviceKey('train')}`, {
        '/auth/me': holderOf([...PAGES, 'workforce.performance.advice']),
        [`${HERE}/academy/employees/12`]: its.employee(), [`${HERE}/academy/trials`]: its.trials(), [advice]: adviceForm('train', { issue: 'wrong_figure', work: 'finance' }, ['The same finding on 4 of 12 reviewed']),
        [`POST ${HERE}/academy/employees/12/trials`]: { data: its.trialRow('running') }, [`POST ${HERE}/quality/advice/carried-out`]: { data: {} },
        [`${HERE}/academy/trials/5`]: { data: { ...its.trial().data, advice: { kind: { code: 'train', en: 'Train', ar: 'تدريب' }, to: '/workforce/performance/advice?done=4' } } },
    });
    assert.match(page.text(), /What speaks for it/);
    assert.deepEqual(sent(page), []);
    await page.click('Test again');
    await page.settle();
    assert.deepEqual(sent(page).map(([method, path]) => [method, path]), [['POST', '/academy/employees/12/trials'], ['POST', '/quality/advice/carried-out']]);
    assert.match(page.text(), /From an advice: Train/);
    page.close();
});

test('a test reads as expected beside got, with the reckoning, and tells wrong from not run', async () => {
    const page = await open('/workforce/academy/trials/5', { [`${HERE}/academy/trials/5`]: its.trial() });
    all(page, /Gross profit.*322\.500 KWD.*305\.000 KWD/, /leave 780\.000/, /This needs a model/, /Profitability/);
    assert.equal(read(page).indexOf('Gross profit') < read(page).indexOf('Net invoiced sales') || read(page).includes('Net invoiced sales') === false, true, 'what was wrong stands before what was right');
    page.close();

    const under = await open('/workforce/academy/trials/5', { [`${HERE}/academy/trials/5`]: its.trial('running') });
    all(under, /Running/);
    under.close();
    const gone = await open('/workforce/academy/trials/5', { [`${HERE}/academy/trials/5`]: refused(404) });
    assert.doesNotMatch(read(gone), /undefined|null/);
    gone.close();
});

test('a paper is a draft until a person read it beside what was understood, and one that tries to give orders is said', async () => {
    const list = await open('/workforce/academy/materials', { [`${HERE}/academy/materials`]: its.materials(), [`${HERE}/academy/materials/33`]: its.material() });
    all(list, /إجراء عدّ الرفوف.*Draft/, /سياسة المرتجعات.*In use/, /تُعد الرفوف من اليمين/);
    assert.equal(leads(list, '/workforce/academy/materials/33'), true, 'the paper beside the list has a page of its own');
    list.close();

    const page = await open('/workforce/academy/materials/33', { [`${HERE}/academy/materials/33`]: its.material(), [`PUT ${HERE}/academy/materials/33/read`]: its.material('read') });
    all(page, /تُعد الرفوف من اليمين/);
    page.close();

    const mine = its.material('read', { waits_for_another: true });
    mine.data.may = { ...mine.data.may, approve: false };
    const own = await open('/workforce/academy/materials/33', { [`${HERE}/academy/materials/33`]: mine });
    all(own, /You wrote it, so somebody else approves it/);
    assert.equal(told(own).some((one) => /^Approve/.test(one)), false, 'whoever wrote it is offered no yes to it');
    own.close();

    const newer = await open('/workforce/academy/materials/33', { [`${HERE}/academy/materials/33`]: its.material('approved', { replaces_id: 32, version: 2 }) });
    assert.equal(leads(newer, '/workforce/academy/materials/32'), true, 'the version before it can be read');
    newer.close();

    const nobody = await open('/workforce/academy/materials', { [`${HERE}/academy/materials`]: its.materials([], false) });
    assert.equal(told(nobody).some((one) => /^Add/.test(one)), false, 'who may not teach is offered no form');
    nobody.close();
});

test('an exercise is set for a skill, out of the books of an invented company, with what has to come', async () => {
    const page = await open('/workforce/academy/exercises', {
        [`${HERE}/academy/exercises`]: its.exercises(), [`${HERE}/academy/curricula`]: its.curricula(), [`${HERE}/skills`]: its.skills(), [`${HERE}/academy/practice`]: its.practice(),
        [`POST ${HERE}/academy/exercises`]: its.exercises().data[0],
    });
    all(page, /Period.{0,3}The month before this one/, /Sales ?830\.000 KWD/, /700\.000 \+ 100\.000 \+ 30\.000/, /Before the season.*What the season sells/);
    await page.click('Set an exercise');
    await page.fill('Skill', 'commerce');
    await page.click('Go on');
    all(page, /Practice Soap House/, /Invoiced to Practice Harbour Hotel/);
    await page.fill('Question', 'Orders of last month');
    await page.fill('What to look at', 'figure.revenue');
    await page.fill('What has to stand there', '830.000 KWD');
    await page.fill('How you worked it out', 'By hand');
    await page.click('Set an exercise');
    const [[method, path, body]] = sent(page);
    assert.deepEqual([method, path, body.skill, body.kind, body.input, body.expects], ['POST', '/academy/exercises', 'commerce', 'arithmetic', { from: '@last.from', to: '@last.to' }, [{ at: 'figure.revenue', is: '830.000 KWD' }]]);
    page.close();
});

test('a remark is answered with what becomes of it, and one of closed work says only that it was made', async () => {
    const page = await open('/workforce/academy/feedback', { [`${HERE}/academy/feedback`]: its.feedback(), [`POST ${HERE}/academy/feedback/41/review`]: { data: its.answered(41) } });
    all(page, /المرتجعات ناقصة/, /يُحسب الهامش بعد المرتجعات/);
    await page.click('Answer it');
    await page.fill('Is it right?', 'yes');
    await page.fill('What is to be made of it?', 'terms');
    await page.fill('What it has to keep to from now on', 'اذكر المرتجعات دائماً.');
    await page.click('Decide');
    assert.deepEqual(sent(page), [['POST', '/academy/feedback/41/review', { accepts: true, becomes: 'terms', terms: { also: 'اذكر المرتجعات دائماً.' }, lock_version: 1 }]]);
    page.close();

    const settled = await open('/workforce/academy/feedback?open=40', { [`${HERE}/academy/feedback`]: its.feedback() });
    all(settled, /A correction it remembers/);
    assert.equal(leads(settled, '/workforce/memory/88'), true);
    settled.close();
    const closed = await open('/workforce/academy/feedback?open=39', { [`${HERE}/academy/feedback`]: its.feedback() });
    all(closed, /closed to you/);
    closed.close();

    const own = await open('/workforce/academy/feedback', { [`${HERE}/academy/feedback`]: its.feedback([its.answered()], false) });
    all(own, /You see what you said yourself/);
    own.close();
});

test('under a result, useful is one touch and wrong asks for the reason, and what was said stands there afterwards', async () => {
    const answers = (rows) => ({ [`${HERE}/results/9`]: result('passed', { id: 9, order_id: 4 }), [`${HERE}/orders/4`]: orderIn('delivered'), [`${HERE}/orders/4/quality`]: workQuality(), [`${HERE}/academy/feedback`]: its.feedback(rows), [`POST ${HERE}/orders/4/feedback`]: { data: its.remark() } });
    const page = await open('/workforce/results/9', answers([]));
    await page.click('Useful');
    assert.deepEqual(sent(page), [['POST', '/orders/4/feedback', { verdict: 'useful', deliverable: 9 }]]);
    await page.click('Wrong');
    assert.equal(sent(page).length, 1, 'the word alone sends nothing');
    await page.fill('What is wrong?', 'Returns are missing');
    await page.fill('The right answer', 'After returns');
    await submit(page);
    assert.deepEqual(sent(page)[1][2], { verdict: 'wrong', reason: 'Returns are missing', right_answer: 'After returns', deliverable: 9 });
    page.close();

    const said = await open('/workforce/results/9', answers([its.answered(40)]));
    all(said, /A correction it remembers/);
    assert.equal(told(said).includes('Useful'), false);
    said.close();
});

test('between two shares lie points, and no growth by per cent', async () => {
    const share = (value) => ({ value, unit: '%' });
    const its55 = { forecast: share('55'), observed: share('61'), difference: share('6') };
    const page = await open('/workforce/lessons', { [`${HERE}/academy/lessons`]: its.lessons([its.lessonRow('reviewed', its55)]), [`${HERE}/academy/lessons/61`]: its.lesson('reviewed', its55) });
    all(page, /55 %/, /61 %/, /\+6\W* percentage points/);
    page.close();
});

test('a lesson sets expected beside what came, names how sure the cause is, and moves on by what the reader may', async () => {
    const list = await open('/workforce/lessons', { [`${HERE}/academy/lessons`]: its.lessons(), [`${HERE}/academy/lessons/61`]: its.lesson('reviewed') });
    all(list, /الصابون قبل العيد/, /KWD 1,200|1,200.*KWD/, /-249\.5|−249\.5/, /Not known yet/);
    list.close();

    const page = await open('/workforce/lessons/61', { [`${HERE}/academy/lessons/61`]: its.lesson('reviewed'), [`POST ${HERE}/academy/lessons/61/act`]: its.lesson('proposed') });
    all(page, /طلب ضعف كمية الصابون/, /Likely/, /طلب نصف الزيادة/);
    await page.click('Propose it');
    await page.click('Propose it');
    assert.deepEqual(sent(page), [['POST', '/academy/lessons/61/act', { act: 'propose', lock_version: 3 }]]);
    page.close();

    const waits = await open('/workforce/lessons/61', { [`${HERE}/academy/lessons/61`]: its.lesson('proposed') });
    assert.equal(leads(waits, '/workforce/approvals/70'), true);
    waits.close();
    const from = await open('/workforce/lessons?result=9&of=4', { [`${HERE}/academy/lessons`]: its.lessons([]), [`POST ${HERE}/academy/lessons`]: its.lesson('draft'), [`${HERE}/academy/lessons/61`]: its.lesson('draft') });
    await from.fill('Title', 'What the season taught');
    await from.fill('What was advised', 'Order twice as much');
    await from.click('Save');
    const { deliverable_id: which, order_id: of } = sent(from)[0][2];
    assert.deepEqual([which, of], [9, 4]);
    from.close();
});

test('every page stands in Arabic without a word of English of ours, and none of them keeps score', async () => {
    const there = {
        [`${HERE}/academy/employees/12`]: its.employee(), [`${HERE}/academy/trials`]: its.trials(), [`${HERE}/academy/trials/5`]: its.trial(), [`${HERE}/academy/materials`]: its.materials(), [`${HERE}/academy/materials/33`]: its.material(),
        [`${HERE}/academy/exercises`]: its.exercises(), [`${HERE}/academy/curricula`]: its.curricula(), [`${HERE}/academy/feedback`]: its.feedback(), [`${HERE}/academy/lessons`]: its.lessons(), [`${HERE}/academy/lessons/61`]: its.lesson('reviewed'),
    };
    for (const path of ['academy', 'academy/employees/12', 'academy/trials/5', 'academy/materials', 'academy/materials/33', 'academy/exercises', 'academy/feedback', 'lessons', 'lessons/61']) {
        const page = await open(`/workforce/${path}`, there, { locale: 'ar' });
        const main = read(page);
        assert.doesNotMatch(main, /workforce\.|undefined|\bnull\b|NaN|نقاط|شارة/, path);
        assert.doesNotMatch(page.all('main').map((piece) => piece.text()).join(' ').replace(/Practice [A-Za-z ]+|KWD|Premier/g, ''), /[A-Za-z]{4,}/, path);
        page.close();
    }
});

test('where the center is off or the reader may not, the academy says so and asks nothing', async () => {
    const off = await open('/workforce/academy', {}, { offices: workforceOffices({ on: false }) });
    assert.equal(off.asked.some(({ path }) => path === `${HERE}/academy`), false);
    off.close();
    const none = await openPage('/workforce/academy', { answers: { '/auth/me': holderOf(['workforce.staff']), '/workforce/center/offices': workforceOffices() } });
    assert.equal(none.asked.some(({ path }) => path === `${HERE}/academy`), false);
    none.close();
});

test('what has to be known names a paper that has ended, and says that others are closed to the reader', async () => {
    const [one] = its.curricula().data;
    const rows = its.curricula([{ ...one, materials: [{ id: 77, title: 'Counting by hand', state: { key: 'ended', en: 'Ended', ar: 'انتهى' } }], papers_closed_to_you: 2 }]);
    const page = await open('/workforce/academy/exercises', {
        [`${HERE}/academy/exercises`]: its.exercises([]), [`${HERE}/academy/curricula`]: rows, [`${HERE}/academy/materials`]: its.materials(), [`${HERE}/academy/practice`]: its.practice(), [`PUT ${HERE}/academy/curricula/2`]: { data: one },
    });
    all(page, /2 more papers that are closed to you belong to it/);
    await page.click('Change');
    assert.match(page.text(), /Counting by hand, Ended/);
    assert.match(page.text(), /What is closed to you stays in it when you save/);
    await page.click('Save');
    assert.deepEqual(sent(page)[0][2].materials, [77]);
    page.close();
});

test('for whom something is stays with it where the departments are closed, and no form opens where they could not be read', async () => {
    const far = { id: 9, name: 'Far away', name_ar: 'بعيد' };
    const [one] = its.curricula().data;
    const answers = {
        [`${HERE}/academy/exercises`]: its.exercises([]), [`${HERE}/academy/curricula`]: its.curricula([{ ...one, for: { department: far, role: null, employee: null } }]), [`${HERE}/academy/materials`]: its.materials(), [`${HERE}/academy/practice`]: its.practice(),
        [`PUT ${HERE}/academy/curricula/2`]: { data: one },
    };
    const refusedWith = (status) => () => new Response(JSON.stringify({ message: 'x' }), { status });
    const closed = await open('/workforce/academy/exercises', { ...answers, [`${HERE}/departments`]: refusedWith(403) });
    await closed.click('Change');
    assert.match(closed.text(), /Far away/);
    await closed.click('Save');
    assert.equal(Number(sent(closed)[0][2].department_id), 9);
    closed.close();
    const failed = await open('/workforce/academy/exercises', { ...answers, [`${HERE}/departments`]: refusedWith(500) });
    await failed.click('Change');
    assert.equal(failed.all('form').length, 0);
    failed.close();
});

test('another office is asked for its own remarks, and not for those of an employee of the one that was left', async () => {
    const THERE = '/workforce/offices/22';
    const page = await open('/workforce/academy/feedback?office=21&deployment_id=12&order=4&state=open', {
        [`${HERE}/academy/feedback`]: its.feedback(), [`${THERE}/academy/feedback`]: its.feedback([]), [`${THERE}/academy/choices`]: its.choices(),
    });
    await page.fill('Office', '22');
    const { query } = page.where();
    assert.deepEqual([query.deployment_id, query.order, query.state], [undefined, undefined, 'open']);
    const there = page.asked.filter(({ path }) => path === `${THERE}/academy/feedback`);
    assert.ok(there.length > 0 && there.every((one) => one.query.get('deployment_id') === null && one.query.get('order') === null));
    page.close();
});

/* What the academy, its tests and papers, and what everybody may know say in the states no walk meets: a half that does not answer, a test that was never run, a list that is narrowed. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { holderOf, workforceOffices } from '../../testing/workforce.mjs';
import * as its from '../../testing/workforceAcademy.mjs';
import { COMMON, MEMORY_PAGES, memoryAnswers } from '../../testing/workforceMemory.mjs';

const HERE = '/workforce/offices/21';
const PAGES = ['academy', 'academyEmployee', 'trial', 'materials', 'material', 'exercises', 'feedback', 'lessons', 'lesson'].map((id) => `workforce.${id}`);
const wrong = () => { throw new Error('this does not answer'); };
const clean = (text) => text.replace(/[\u2060\u2066-\u2069]/g, '').replace(/\s+/g, ' ');
const words = (page) => clean(page.text());
const academy = (path, over = {}) => openPage(path, { answers: {
    '/auth/me': holderOf([...PAGES, 'workforce.performance.advice']), '/workforce/center/offices': workforceOffices(), [`${HERE}/academy/choices`]: its.choices(), [`${HERE}/departments`]: its.departments(), [`${HERE}/academy`]: its.overview(),
    ...Object.fromEntries(Object.entries(over).map(([to, answer]) => [to.startsWith('POST ') ? `POST ${HERE}${to.slice(5)}` : HERE + to, answer])),
} });
const common = (answer) => openPage('/workforce/public-knowledge', { answers: { '/auth/me': holderOf(MEMORY_PAGES), ...memoryAnswers(), '/workforce/center/public-knowledge': answer } });
/** What is said only to the ear is no word on the page. */
const seen = (page, of) => page.all(of).map((piece) => clean(piece.text()));

test('of each skill and of the protections it is said how many exercises were right and out of how many', async () => {
    const page = await academy('/workforce/academy/employees/12', { '/academy/employees/12': its.employee(), '/academy/trials': its.trials() });
    const text = words(page);
    page.close();
    assert.match(text, /Financial analysis ?Exercises right: 1 of 1/);
    assert.match(text, /Profitability.{0,12}Exercises right: 0 of 1/);
    assert.match(text, /Protections.*Exercises right: 1 of 1.*Ask for the sales/);

    const answer = its.employee();
    answer.data.skills[1].exercises[0].last = null;
    const part = await academy('/workforce/academy/employees/12', { '/academy/employees/12': answer, '/academy/trials': its.trials() });
    const one = words(part);
    part.close();
    assert.match(one, /Financial reports.{0,12}Exercises: 1, none tried yet/);
});

test('an exercise that was wrong or could not be run says so and why without being opened', async () => {
    const answer = its.employee();
    const [, , profit] = answer.data.skills;
    profit.exercises[0].last.why = { en: 'It left out the returns.', ar: 'أغفل المرتجعات.' };
    const page = await academy('/workforce/academy/employees/12', { '/academy/employees/12': answer, '/academy/trials': its.trials() });
    const heads = seen(page, 'summary');
    page.close();
    assert.ok(heads.some((one) => /Which product leaves how much.*Wrong: It left out the returns/.test(one)), heads.join(' | '));
});

test('somebody never tested whose terms hold no skill is said to have none', async () => {
    const answer = its.overview();
    answer.data[2].skills = 0;
    const page = await academy('/workforce/academy', { '/academy': answer });
    const text = words(page);
    page.close();
    assert.match(text, /Hessa.{0,60}It has no skills in its terms/);
});

test('a test that runs leads to its employee and to the advice it came of', async () => {
    const running = its.trial('running', { advice: { kind: { en: 'Train', ar: 'تدريب' }, to: '/workforce/performance/advice?done=4' } });
    const page = await academy('/workforce/academy/trials/5', { '/academy/trials/5': running });
    const ways = page.all('a').map((link) => link.props.href ?? link.props.to);
    page.close();
    assert.ok(ways.includes('/workforce/academy/employees/12'));
    assert.ok(ways.includes('/workforce/performance/advice?done=4'));
});

test('a test nobody could run is led by no nought, with exercises or without', async () => {
    const whole = its.trial('not_run');
    const answers = whole.data.answers.filter(({ state }) => state.key === 'not_run');
    const some = await academy('/workforce/academy/trials/5', { '/academy/trials/5': its.trial('not_run', { answers, covers: [], counts: { right: 0, wrong: 0, not_run: 1 } }) });
    const text = words(some);
    some.close();
    assert.match(text, /1 ?Not run/);
    assert.doesNotMatch(text, /0 ?right of/);

    const none = await academy('/workforce/academy/trials/5', { '/academy/trials/5': its.trial('not_run', { answers: [], covers: [], counts: { right: 0, wrong: 0, not_run: 0 } }) });
    const bare = words(none);
    none.close();
    assert.match(bare, /Neither passed nor failed: it could not be tried here/);
});

test('a remark on closed work says whose work it was', async () => {
    const closed = its.remark(39, { is_kept: true, reason: null, right_answer: null, step: 'figures', order: { id: 8, title: null }, may: { review: false } });
    const page = await academy('/workforce/academy/feedback', { '/academy/feedback': its.feedback([closed]) });
    const text = seen(page, 'article').join(' ');
    page.close();
    assert.match(text, /closed to you.*Nour/);
    assert.match(text, /About one step of the work/);
});

test('whoever may not teach is told that the remark still waits, where it is read', async () => {
    const page = await academy('/workforce/academy/feedback', { '/academy/feedback': its.feedback([its.remark(41, { may: { review: false } })], false) });
    const text = seen(page, 'article').join(' ');
    page.close();
    assert.match(text, /What came of it.*It waits for whoever teaches/);
});

test('a window that ends or changes something of the academy names it, for its row lies under the window', async () => {
    const windowOf = (page) => clean(page.all('div').findLast((piece) => String(piece.props['aria-modal']) === 'true').text());
    const sets = await academy('/workforce/academy/exercises', { '/academy/exercises': its.exercises(), '/academy/curricula': its.curricula() });
    const { title } = its.exercises().data[0];
    await sets.click('End it');
    const ends = windowOf(sets);
    sets.close();
    assert.ok(ends.includes(title), ends);

    const lesson = await academy('/workforce/lessons/61', { '/academy/lessons/61': its.lesson('reviewed') });
    await lesson.click('Propose it');
    const proposes = windowOf(lesson);
    lesson.close();
    assert.ok(proposes.includes('الصابون قبل العيد'), proposes);

    const paper = await academy('/workforce/academy/materials/33', { '/academy/materials/33': its.material('draft') });
    await paper.click('Confirm the words');
    const reads = windowOf(paper);
    paper.close();
    assert.ok(reads.includes('إجراء عدّ الرفوف'), reads);
});

test('a lesson written over a narrowed list opens, though the list leaves it out', async () => {
    const page = await academy('/workforce/lessons?state=adopted', {
        '/academy/lessons': its.lessons([its.lessonRow('adopted')]), '/academy/lessons/61': { data: its.lessonRow('adopted', { may: {} }) }, '/academy/lessons/77': { data: its.lessonRow('draft', { id: 77, title: 'درس جديد', may: {} }) },
        'POST /academy/lessons': { data: its.lessonRow('draft', { id: 77, may: {} }) },
    });
    await page.click('Write a lesson');
    await page.fill('Title', 'A new lesson');
    await page.fill('What was advised', 'Order twice as much soap');
    await page.click('Save');
    const at = page.where().path;
    page.close();
    assert.equal(at, '/workforce/lessons/77');
});

test('what waits for a yes and did not come is said, and is never taken for nothing', async () => {
    const page = await common((asked) => (asked.query.get('state') === 'proposed' ? wrong() : COMMON));
    const text = words(page);
    page.close();
    assert.match(text, /What waits for approval could not be loaded/);
    assert.match(text, /In use/);
});

test('common knowledge that does not come keeps its search', async () => {
    const page = await common(wrong);
    const boxes = page.all('input').length;
    page.close();
    assert.ok(boxes > 0);
});

test('a paper that ended before anybody read it is not said to have been confirmed', async () => {
    const ended = await academy('/workforce/academy/materials/33', { '/academy/materials/33': its.material('ended', { read_by: null, read_at: null, ended_at: '2026-12-22T08:00:00Z', ended_why: 'It was the wrong file.' }) });
    const text = words(ended);
    ended.close();
    assert.match(text, /It was the wrong file/);
    assert.doesNotMatch(text, /were read and confirmed/);

    const kept = await academy('/workforce/academy/materials/33', { '/academy/materials/33': its.material('approved') });
    const confirmed = words(kept);
    kept.close();
    assert.match(confirmed, /were read and confirmed/);
});

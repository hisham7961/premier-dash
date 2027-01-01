/* What the pages of the quality, the running, the trail and the settings say in the states no walk meets: somebody else was asked, a half that does not answer, nothing opened yet. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { NOT_THERE_YET, holderOf, workforceOffices } from '../../testing/workforce.mjs';
import { GOV_PAGES, govAnswers } from '../../testing/workforceGov.mjs';
import { OPS_PAGES, health, opsAnswers } from '../../testing/workforceOps.mjs';
import { AUDITOR, line, models, review, reviews } from '../../testing/workforceQuality.mjs';

const HERE = '/workforce/offices/21';
const wrong = () => { throw new Error('this does not answer'); };
const words = (page) => page.text().replace(/[\u2060\u2066-\u2069]/g, '').replace(/\s+/g, ' ');
const at = (pages, answers) => (path, over = {}) => openPage(path, { answers: { '/auth/me': holderOf(pages.map((one) => (one.includes('.') ? one : `workforce.${one}`))), '/workforce/center/offices': workforceOffices(), ...answers(over) } });
const quality = at(['quality', 'workforce.quality.reviews', 'workforce.quality.item', 'workforce.quality.rules', 'models'], (over) => Object.fromEntries(Object.entries(over).map(([path, answer]) => [HERE + path, answer])));
const gov = at(GOV_PAGES, govAnswers);
const ops = at(OPS_PAGES, opsAnswers);

test('whoever may judge what somebody else was asked to look at is told of whom it was asked', async () => {
    const other = await quality('/workforce/quality/reviews/41', { '/quality/reviews/41': review({}, line(41, { reviewer: AUDITOR })) });
    const text = words(other);
    other.close();
    assert.match(text, /Your verdict/);
    assert.match(text, /Waits for ?(H )?Hessa/);

    const own = await quality('/workforce/quality/reviews/41', { '/quality/reviews/41': review() });
    const alone = words(own);
    own.close();
    assert.doesNotMatch(alone, /Waits for/);
});

test('a review nobody needs any longer still says whom it was with', async () => {
    const page = await quality('/workforce/quality/reviews/41', { '/quality/reviews/41': review({ may: [] }, line(41, { state: 'withdrawn', reviewer: AUDITOR })) });
    const text = words(page);
    page.close();
    assert.match(text, /No longer needed/);
    assert.match(text, /Was with ?(H )?Hessa/);
});

test('a review that was given is never said to have been asked of nobody', async () => {
    const page = await quality('/workforce/quality/reviews', { '/quality/reviews': reviews([line(41, { verdict: 'accepted', reviewer: null })]) });
    const text = words(page);
    page.close();
    assert.match(text, /Reviewed by/);
    assert.doesNotMatch(text, /Nobody was asked/);
});

test('the reviews stand where the drawing over them does not answer, and no place waits for it', async () => {
    const page = await quality('/workforce/quality/reviews', { '/quality/reviews': (asked) => (asked.query.get('per_page') === '50' && !asked.query.get('state') ? wrong() : reviews([line(41, { title: 'The margin of November' })])) });
    const text = words(page);
    const beds = page.all('span').filter(({ props }) => /reg__bed|reg__coming/.test(String(props.class ?? ''))).length;
    page.close();
    assert.match(text, /The margin of November/);
    assert.equal(beds, 0);
});

test('a model that was evaluated and of which nothing can be counted is not called one that was never asked', async () => {
    const answer = models();
    for (const { models: some } of answer.data) for (const one of some) if (one.id === 3) Object.assign(one, { evaluated_on: '2026-12-01', why: { code: 'too_few_cases', en: 'It was asked too few cases.', ar: 'سُئل حالات أقل من اللازم.' } });
    const page = await quality('/workforce/models', { '/quality/models': answer });
    const text = words(page);
    page.close();
    assert.doesNotMatch(text, /Not evaluated yet/);
    assert.match(text, /House Model Not known/);
});

test('that nothing is late and no time was missed is said, and not left out', async () => {
    const { work, schedules } = health().data;
    const page = await ops('/workforce/health?office=21', { '/health': health({ work: { ...work, overdue: 0 }, schedules: { ...schedules, missed: 0 } }) });
    const of = words(page).match(/Nothing under: [^.]*\./)?.[0] ?? '';
    page.close();
    assert.match(of, /Late/);
    assert.match(of, /Missed/);
});

test('a trail that does not come leaves what narrows it, for that may stand in its way', async () => {
    const page = await gov('/workforce/trail?person=6&from=2026-12-01', { '/trail': wrong });
    const text = words(page);
    const from = page.all('input').map(({ props }) => props.id);
    page.close();
    assert.match(text, /Try again|Retry/i);
    assert.match(text, /What happened/);
    assert.ok(from.includes('trail-from'), 'the days as well');
});

test('before the first office is opened a group can have one, and it is said which companies stand here', async () => {
    const company = (id, name) => ({ id: null, kind: 'company', name, name_ar: name, companies: [{ id, name, name_ar: name }], state: 'none', why: null, may: ['open'] });
    const page = await openPage('/workforce/settings', { invented: NOT_THERE_YET, answers: {
        '/auth/me': holderOf(['workforce.settings']), '/workforce/center/offices': { data: { on: true, may: ['turn'], offices: [company(9, 'Dune Studio'), company(10, 'Palm Works')] } },
    } });
    const text = words(page);
    const acts = page.all('button').map((one) => one.text());
    await page.click('Open an office of a group');
    const asked = words(page);
    page.close();
    assert.ok(acts.includes('Open an office of a group'));
    assert.match(asked, /Its companies cannot be changed later/);
    assert.match(text, /whose books you hold completely/);
});

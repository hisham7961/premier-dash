/* What a company tried in its advertising, one of them, and what its creatives are about. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../../testing/openPage.mjs';
import { enterpriseCenter } from '../../../testing/enterprise.mjs';
import { plain } from '../../../testing/enterpriseViews.mjs';
import { awaitsOf, stepsOf } from '../../../lib/enterprise/experiments.js';

const at = '/enterprise/companies/7';
const one = (over = {}) => ({
    id: 5, title: 'Boxes without a discount', question: 'Do people buy without it?', expected: 'Two of a hundred buy', changed: 'No discount is named', place: 'Kuwait', language: 'en', starts_on: '2026-05-10', ends_on: '2026-05-20', control: 'chance',
    control_how: 'The platform drew them', left_out_percent: 17, measure: 'bought', state: 'drafted', groups: [], measured: null, result: null, verdict: null, conclusion: null, limits: null, written_by: 'Invented Person', read_by: null, read_at: null,
    created_at: '2026-05-01T08:00:00Z', lock_version: 1, decision: null, ...over,
});
const was = one({
    state: 'read', groups: [{ key: 'shown', name: 'Saw it', people: 10000, results: 300 }, { key: 'left_out', name: 'Did not', people: 2000, results: 40 }], result: 'randomised', verdict: 'more', read_by: 'Second Person', read_at: '2026-05-25T08:00:00Z',
    measured: { rate_shown: '3.00', rate_left_out: '2.00', difference: '1.00', from: '0.30', to: '1.70', lift: '50.00', extra: '100.0', draw_held: true }, limits: 'One country', conclusion: 'It works without',
});
const open = (path, answers, rest = {}) => openPage(path, { answers: { '/enterprise/center': enterpriseCenter(), ...answers }, ...rest });
const read = (page) => plain(page.text());
const page1 = { current_page: 1, last_page: 1, per_page: 25, total: 1 };

test('the next step of an experiment follows from where it stands', () => {
    assert.deepEqual([stepsOf(one()), stepsOf(one({ state: 'running' })), stepsOf(one({ state: 'ended' })), stepsOf(was), stepsOf({ ...was, decision: { id: 1 } })], [['begin', 'change'], ['end'], ['read', 'board'], ['board'], []]);
});

test('what stands in the way of beginning is named before the step that the server would refuse', () => {
    const at = (over) => awaitsOf(one(over), '2026-05-10');
    assert.deepEqual(at({ starts_on: null }), { key: 'firstDay', act: 'change' });
    assert.deepEqual(at({ control_how: null }), { key: 'how', act: 'change' });
    assert.deepEqual(at({ starts_on: '2026-05-11' }), { key: 'waitsForDay', act: null });
    assert.deepEqual(at({}), { key: 'begin', act: 'begin' });
    assert.deepEqual([at({ state: 'running' }).act, at({ state: 'ended' }).act, awaitsOf(was, '2026-05-30').act, awaitsOf({ ...was, decision: { id: 1 } }, '2026-05-30')], ['end', 'read', 'board', null]);
});

test('what was tried stands with how it was compared, and nothing yet says what to do', async () => {
    const page = await open('/enterprise/marketing/experiments?entity=7', { [`${at}/experiments`]: { data: [was, one({ id: 6, title: 'A second one', control: 'none' })], meta: page1 } });
    const text = read(page);
    /*
     * "Not read yet" is no longer printed against a row that has none. The register says the state of each row — and
     * where the rows agree on one, says it once under the count instead — so an experiment nobody has read is told by
     * its own state, and the lead counts the ones that ended and are waiting. A word on row after row for the
     * ordinary case hid the row that differed (SYSTEM.md: the usual state carries no word and no colour).
     */
    for (const words of ['Boxes without a discount', 'by chance, more among those who saw it', 'More among those who saw it, by chance', 'nobody is left out', 'Draft']) assert.ok(text.includes(words), words);
    assert.ok(!text.includes('Not read yet'), 'the ordinary case is not printed on a row');
    page.close();

    const none = await open('/enterprise/marketing/experiments?entity=7', { [`${at}/experiments`]: { data: [], meta: { ...page1, total: 0 } } });
    assert.ok(read(none).includes('Nothing was tried yet'));
    // Whoever may write one writes the first from here; anybody else is offered nothing.
    await none.click('Write an experiment');
    assert.match(read(none), /Save the draft/);
    none.close();
    const reads = await open('/enterprise/marketing/experiments?entity=7', { [`${at}/experiments`]: { data: [], meta: { ...page1, total: 0 } } }, { permissions: ['enterprise.view', 'enterprise.view_marketing'] });
    assert.ok(read(reads).includes('Nothing was tried yet') && !read(reads).includes('Write an experiment'));
    reads.close();
});

test('one that is over and that nobody has read is asked for by its state, and named over what was tried', async () => {
    const over = one({ id: 6, title: 'A second one', state: 'ended' });
    const list = (ended) => ({ query }) => {
        const rows = { ended, read: [was] }[query.get('state')] ?? [was, ...ended];

        return { data: rows, meta: { ...page1, total: rows.length } };
    };

    const page = await open('/enterprise/marketing/experiments?entity=7', { [`${at}/experiments`]: list([over]) });
    assert.match(read(page), /Ended, waiting to be read[\s\S]*A second one/);
    assert.ok(page.asked.some(({ path, query }) => path === `${at}/experiments` && query.get('state') === 'ended'));
    page.close();

    // One that runs meanwhile stands beside it under its own title, and never in its place.
    const runs = one({ id: 7, title: 'A third one', state: 'running' });
    const two = await open('/enterprise/marketing/experiments?entity=7', { [`${at}/experiments`]: ({ query }) => (query.get('state') ? list([over])({ query }) : { data: [runs, was, over], meta: { ...page1, total: 3 } }) });
    assert.match(read(two), /Ended, waiting to be read\s*A second one[\s\S]*Running now\s*A third one/);
    two.close();

    const none = await open('/enterprise/marketing/experiments?entity=7', { [`${at}/experiments`]: list([]) });
    assert.doesNotMatch(read(none), /Ended, waiting to be read/);
    none.close();

    // Drafts alone: nothing was read and nothing is under way, so the list opens with its own count.
    const headsOf = (page) => page.all('header').map((head) => JSON.stringify(head.props.class ?? '')).join(' ');
    const drafts = await open('/enterprise/marketing/experiments?entity=7', { [`${at}/experiments`]: ({ query }) => (query.get('state') ? { data: [], meta: { ...page1, total: 0 } } : { data: [one()], meta: { ...page1, total: 1 } }) });
    assert.match(headsOf(drafts), /reg__head--band/);
    drafts.close();
});

test('one that was read tells its span and its limits, and calls only a drawn one by chance', async () => {
    const page = await open('/enterprise/marketing/experiments/5?entity=7', { [`${at}/experiments/5`]: { data: was } });
    const text = read(page);
    for (const words of ['Chance decided who was left out', '3.00', '1.00 of a hundred people', '0.30 and 1.70', '50.0 of a hundred', 'One country', 'Bring before the board']) assert.ok(text.includes(words), words);
    page.close();

    const seen = await open('/enterprise/marketing/experiments/5?entity=7', { [`${at}/experiments/5`]: { data: { ...was, result: 'observed', measured: { ...was.measured, draw_held: false }, decision: { id: null, state: null, link: null, lessons: [] } } } }, { locale: 'ar' });
    const arabic = read(seen);
    for (const words of ['لم يُستبعد أحد بالمصادفة', 'خرجت المجموعتان بحجم يختلف', 'المركز الاستراتيجي غير متاح لك']) assert.ok(arabic.includes(words), words);
    seen.close();
});

test('a plan that was written late or named no share says why chance is not told', async () => {
    for (const [why, words, held] of [['written_late', 'written or changed after its first day', true], ['no_share', 'Nobody said before how many', null]]) {
        const page = await open('/enterprise/marketing/experiments/5?entity=7', { [`${at}/experiments/5`]: { data: { ...was, result: 'observed', measured: { ...was.measured, draw_held: held, why_observed: why } } } });
        const text = read(page);
        assert.ok(text.includes(words), words);
        assert.ok(!text.includes('Nobody was left out by chance'), 'what is not known is not denied');
        page.close();
    }
});

test('one that was ended before its planned day says so in the list and beside its result', async () => {
    for (const [planned, isEarly] of [['2026-05-31', true], ['2026-05-20', false], [null, false]]) {
        const its = { ...was, planned_until: planned };
        const list = await open('/enterprise/marketing/experiments?entity=7', { [`${at}/experiments`]: { data: [its], meta: page1 } });
        assert.equal(read(list).includes(', ended before its planned day'), isEarly, String(planned));
        list.close();

        const page = await open('/enterprise/marketing/experiments/5?entity=7', { [`${at}/experiments/5`]: { data: its } });
        assert.equal(read(page).includes('can take an accident for a result'), isEarly, String(planned));
        assert.equal(read(page).includes('Planned last day'), isEarly, String(planned));
        page.close();
    }
});

test('who may only read is offered no step', async () => {
    const page = await open('/enterprise/marketing/experiments/5?entity=7', { [`${at}/experiments/5`]: { data: one() } }, { permissions: ['enterprise.view', 'enterprise.view_marketing'] });
    assert.ok(!read(page).includes('It has begun'));
    page.close();
});

test('a creative says whether somebody gave it a theme', async () => {
    const page = await open('/enterprise/marketing/themes?entity=7', { [`${at}/creative-themes`]: { data: [
        { source: 4, account: 'Invented account', key: 'k1', headline: 'A box to give', format: 'image', language: 'en', theme: 'Gift' }, { source: 4, account: 'Invented account', key: 'k2', headline: null, format: null, language: null, theme: null },
    ], themes: ['Gift'], meta: { ...page1, total: 2 } } });
    const text = read(page);
    for (const words of ['A box to give', 'Gift', 'k2', 'Not said', 'Give a theme', 'Change']) assert.ok(text.includes(words), words);
    page.close();
});

/*
 * The legal assistant of one entity, opened and read: an answer over what it stands on, and a review by
 * the executives step by step.
 *
 * What has to hold: an amount that was worked out says so, a step the reader may not have keeps its
 * place and says so, what waits for approval is not told as done, what nothing could establish is said
 * to be not established, and an assistant that cannot be asked says why.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { estimate, money, unavailable } from '../../testing/legal.mjs';
import { inOrder, visit } from '../../testing/visit.mjs';

const ENTITY = '/legal/entities/1';
const said = (en) => ({ en, ar: `${en} بالعربية` });
const word = (code, en) => ({ code, ...said(en) });

/* ── A review by the executives ──────────────────────────────────────────────────────── */

const figure = (label, amount, basis, engine = 'Books in Odoo', version = '3') => ({
    key: 'invented', label: said(label), about: null, on: null, kind: 'money', amount, basis: said(basis), engine: { ...word('invented', engine), version }, company: null,
});
const head = (step, title, role, state) => ({ step, title: said(title), role: { key: 'invented', ...said(role) }, state, why: null, withheld: false });
const taxes = (over = {}) => ({
    ...head('taxes', 'Tax', 'AI Tax Advisor', word('done', 'Done')), finished_at: '2026-12-22T08:01:00Z',
    engine: { ...word('tax_position', 'Tax position'), version: '4' }, basis: word('mixed', 'Partly on record, partly worked out'),
    figures: [], findings: [], findings_not_listed: 0, rule_versions: [], made: [], words: null, ...over,
});
const review = (over = {}) => ({
    id: 3, legal_entity_id: 1, state: word('finished', 'Finished'), is_over: true, cause: word('asked', 'Somebody asked for it'), why: null,
    asked_by: 'Second reader', is_mine: false, period: { from: '2026-01-01', to: '2026-12-22' }, days_ahead: 90, with_words: false,
    asked_at: '2026-12-22T08:00:00Z', finished_at: '2026-12-22T08:02:00Z',
    conclusion: { withheld: false, ...word('action_needed', 'There is something to do'), about: said('What is open is listed below.'), because: [], open: [] },
    steps: [taxes()], statement: said('A review aid.'), ...over,
});
const reviewed = (one, options, look) => visit('/legal/workspace/reviews/3?entity=1', { [`${ENTITY}/executive-reviews/3`]: { data: one } }, options, look);

test('a step says who took it, where each figure was read, which of them was worked out, and what still waits for approval', async () => {
    const step = taxes({
        figures: [
            figure('Tax posted, net', money('1250.500'), 'On record'),
            figure('Tax on sales by the approved rules', estimate('1300.250', 'The approved rate on recorded sales.'), 'Worked out', 'Approved tax rules', 'rules:9f2c'),
            figure('Still to pay', unavailable('nothing_recorded', 'Nobody has recorded what was paid.', 'لم يسجّل أحد ما دُفع.'), 'Not known'),
        ],
        rule_versions: [{ id: 5, ...said('Example return (2026-1)'), href: '/legal/rules/versions/5' }],
        made: [{
            kind: word('approval', 'Request for approval'), id: 9, new: true, due_on: '2026-12-31', obligation_id: 3, rule_version_id: 5,
            title: said('File the yearly return'), state: word('pending', 'Waiting'), href: '/legal/approvals?request=9',
        }],
    });
    const text = await reviewed(review({ steps: [step] }));

    inOrder(
        text, 'What the review concludes', 'There is something to do', 'Step 1: Tax', 'Done', 'AI Tax Advisor', 'From: Tax position, version 4',
        'Tax posted, net', 'From: Books in Odoo, version 3', 'On record', '1,250.500',
        'Tax on sales by the approved rules', 'From: Approved tax rules', 'Worked out', '1,300.250', 'Estimate',
        'Still to pay', 'Not known', 'Not available',
        'The approved rate on recorded sales.', 'Nobody has recorded what was paid.',
        'Rules it rests on', 'Example return (2026-1)',
        'Work and requests', 'File the yearly return', 'Request for approval', 'By Dec 31, 2026', 'Under: Example return (2026-1)', 'Opened by this review', 'Waiting',
    );
    assert.doesNotMatch(text, /rules:9f2c/, 'a mark made from rules, which says nothing to anybody');
});

test('a step that may not be shown keeps its place and says so, and so does the conclusion that rests on it', async () => {
    const kept = {
        ...head('liquidity', 'Cash', 'AI CFO', word('done', 'Done')), withheld: true,
        withheld_because: said('This covers something you no longer have access to, so it cannot be shown.'),
    };
    const text = await reviewed(review({
        conclusion: { withheld: true, code: null, ...said('The conclusion rests on a step that cannot be shown to you.'), about: null, because: [], open: [] },
        steps: [taxes(), kept],
    }), { permissions: ['legal.view'] });

    inOrder(text, 'The conclusion rests on a step that cannot be shown to you.', 'Step 1: Tax', 'Step 2: Cash', 'AI CFO', 'This covers something you no longer have access to');
    assert.doesNotMatch(text, /There is something to do|Nothing open was found/);
});

test('a review under way says so, and names the steps still to come', async () => {
    const text = await reviewed(review({
        state: word('running', 'At work'), is_over: false, finished_at: null, conclusion: null,
        steps: [taxes(), head('risks', 'Risk', 'AI Risk Analyst', word('waiting', 'Not reached yet'))],
    }));

    inOrder(text, 'It is under way', 'Step 1: Tax', 'Done', 'Step 2: Risk', 'Not reached yet', 'AI Risk Analyst');
});

test('in Arabic a review keeps every amount and its sign in place', async () => {
    const step = taxes({ figures: [figure('Tax posted, net', money('-1250.500'), 'On record'), figure('Still to pay', estimate('1300.250'), 'Worked out')] });

    await reviewed(review({ steps: [step] }), { locale: 'ar' }, (page) => {
        inOrder(page.text(), 'خلاصة المراجعة', 'الخطوة 1:', 'تقدير');
        assert.deepEqual(page.driftingFigures(), []);
    });
});

/* ── An answer about the entity ──────────────────────────────────────────────────────── */

/** What is on record of the company the questions are about. */
const report = {
    today: '2026-12-21', counts: { applicable: 3, compliant: 1, non_compliant: 1, at_risk: 0, under_review: 0, pending: 1, unknown: 2 },
    rows: [
        { id: 4, topic: 'value_added_tax', title: said('Sales tax return'), jurisdiction: { name: 'Kuwait', name_ar: 'الكويت' }, period_key: '2026-Q3', due_on: '2026-10-30', status: 'non_compliant' },
        { id: 5, topic: 'value_added_tax', title: said('Sales tax return'), jurisdiction: { name: 'Kuwait', name_ar: 'الكويت' }, period_key: '2026-Q2', due_on: '2026-07-30', status: 'compliant' },
        { id: 6, topic: 'licensing', title: said('Trade licence'), jurisdiction: { name: 'Kuwait', name_ar: 'الكويت' }, period_key: '2026', due_on: '2026-02-01', status: 'pending' },
    ],
    missing: { pieces_missing: 1, obligations_unknown: 2, items: [{ stops: 'applicability', input: 'sold', called: said('Taxable turnover') }] },
};
const asking = (over = {}) => ({
    [`${ENTITY}/memory`]: { data: [], meta: {} }, '/ai/status': { data: { ready: true, blockers: [] } },
    '/legal/status/1': { data: report }, [`${ENTITY}/risks`]: { data: [], meta: { open: 7, critical: 1, always_shown: [{ id: 9, title: 'A return went in late', title_ar: 'إقرار متأخر' }] } }, ...over,
});
const answered = (readings) => ({
    data: {
        id: 7, title: 'What is open?', attachments: [],
        messages: [
            { id: 11, role: 'user', state: 'answered', content: 'What is open?', blocks: [], sources: [], attachments: [], asked_about: null, legal: null },
            {
                id: 12, role: 'assistant', state: 'answered', content: null, blocks: [{ type: 'paragraph', text: 'One return is open.' }],
                sources: [{ kind: 'legal_obligation', record_id: 4, label: 'Yearly return 2026', href: '/legal/status/4?entity=1', legal_entity_id: 1 }],
                legal: {
                    draft: true, standing: readings[0].grounding.state, withdrawn: false, unsettled: 0, readings, readings_left_out: 0,
                    entities: [{ id: 1, name: 'First Trading Company W.L.L.', name_ar: 'شركة الأولى للتجارة ذ.م.م' }],
                },
                attachments: [], asked_about: null, answered_by: { agent: 'legal', label: 'Legal', label_ar: 'القانوني' }, tool_calls: 1, model: null,
            },
        ],
    },
    meta: { withheld: 0 },
});
const answer = (readings, options) => visit('/legal/workspace?entity=1&conversation=7', asking({ '/ai/conversations/7': answered(readings) }), options);

test('an answer names the specialist, its sources, and the seven things it stands on in one order', async () => {
    const text = await answer([{
        tool: 'legal_obligations', title: said('Obligations'), grounding: { state: 'grounded', reason: null }, evidence_total: 3,
        disclosure: {
            evidence: [{ kind: 'legal_obligation', id: 4, label: 'Yearly return 2026', href: '/legal/status/4?entity=1', legal_entity_id: 1 }],
            source_version: { rule: 'example_return', title: 'Example return', title_ar: 'الإقرار المثال', version_id: 5, version_label: '2026-1', href: '/legal/rules/versions/5', status: 'in_force', in_force_from: '2026-01-15', in_force_to: null, sources: [] },
            assumptions: [said('The year is the calendar year.')], applicability_basis: said('It is registered in Kuwait.'),
            freshness: { law_as_of: '2026-11-30', data_as_of: '2026-12-21' }, uncertainty: said('The return may still change.'), missing_prerequisite: said('The audited accounts.'), complete: true,
        },
    }]);

    inOrder(
        text, 'One return is open.', 'Stated from approved rules', 'Draft by the assistant, not reviewed', 'First Trading Company W.L.L.', 'What this answer stands on', 'Obligations',
        'Evidence', 'Yearly return 2026', 'and 2 more', 'Law relied on', 'Example return, version 2026-1', 'In force since Jan 15, 2026',
        'Taken as given', 'The year is the calendar year.', 'Why it applies', 'It is registered in Kuwait.',
        'How recent it is', 'The law as of Nov 30, 2026', 'The records as of Dec 21, 2026',
        'What stays uncertain', 'The return may still change.', 'What is missing', 'The audited accounts.',
        'Yearly return 2026', 'Answered by: Legal',
    );
});

test('what nothing could establish is said to be not established, and the answer is not called certain', async () => {
    const text = await answer([{
        tool: 'legal_law', title: said('The rules in force'), grounding: { state: 'uncertain', reason: null }, evidence_total: 0,
        disclosure: { evidence: [], source_version: null, assumptions: [], applicability_basis: null, freshness: null, uncertainty: null, missing_prerequisite: null, complete: false },
    }]);

    inOrder(
        text, 'Not certain', 'Evidence', 'No record was read', 'Law relied on', 'Not established', 'Taken as given', 'Nothing', 'Why it applies', 'Not established',
        'How recent it is', 'Not established', 'What stays uncertain', 'Not established', 'What is missing', 'Nothing',
    );
    assert.doesNotMatch(text, /Stated from approved rules/);
});

/* ── Who may ask, and when nobody can ────────────────────────────────────────────────── */

test('an assistant that cannot be asked says why, and takes no question', async () => {
    const closed = asking({ '/ai/status': { data: { ready: false, blockers: ['No model is approved for use yet.'] } } });

    await visit('/legal/workspace?entity=1', closed, {}, (page) => {
        // Why nothing can be typed is said where one would type, and nothing there takes a word.
        inOrder(page.text(), 'Ask about First Trading Company W.L.L.', 'The assistant is not switched on yet', 'No model is approved for use yet.');
        assert.deepEqual(page.all('textarea').filter((field) => field.props.disabled !== true), []);
        assert.ok(!page.all('button').some((button) => button.text() === 'Ask'));
    });
});

test('before the first question the page says what is on record of what would be asked', async () => {
    await visit('/legal/workspace?entity=1', asking(), {}, (page) => {
        inOrder(
            page.text(), 'of the 3 duties that apply are shown to be met', 'Oct 2026', 'Sales tax return', 'Kuwait', 'thing nobody has recorded', 'Taxable turnover',
            'Until then nobody can say whether 2 duties apply.', 'open risks', '1 is critical:', 'A return went in late',
        );
        assert.equal(page.all('textarea').length, 1);
    });
});

test('what did not come of the record is said once, with the way to ask again', async () => {
    const broken = () => new Response(JSON.stringify({ message: 'No.' }), { status: 500 });

    await visit('/legal/workspace?entity=1', asking({ '/legal/status/1': broken }), {}, (page) => {
        inOrder(page.text(), 'open risks', 'Something went wrong', 'Try again');
        assert.equal(page.all('button').filter((button) => button.text() === 'Try again').length, 1);
    });
});

test('whoever may not read the duties or the risks is not told a figure of them', async () => {
    const shut = () => new Response(JSON.stringify({ error: 'forbidden', message: 'Not for you.' }), { status: 403 });

    await visit('/legal/workspace?entity=1', asking({ '/legal/status/1': shut, [`${ENTITY}/risks`]: shut }), {}, (page) => {
        assert.doesNotMatch(page.text(), /open risks|shown to be met|nobody has recorded/);
        assert.equal(page.all('textarea').length, 1);
    });
});

test('whoever may not ask the assistant starts on the reviews, and is offered no question', async () => {
    const meta = { total: 0, current_page: 1, per_page: 20, last_page: 1, days_ahead: { usual: 90, least: 7, most: 365 }, may_have_words: false };

    await visit('/legal/workspace?entity=1', { [`${ENTITY}/executive-reviews`]: { data: [], meta } }, { permissions: ['legal.view'] }, (page) => {
        assert.equal(page.where().name, 'legal.reviews');
        assert.match(page.text(), /No review yet/);
        assert.ok(!page.all('a').some((link) => link.text() === 'Ask'));
    });
});

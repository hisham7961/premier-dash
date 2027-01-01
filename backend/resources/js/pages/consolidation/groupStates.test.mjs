/*
 * The pages of a group of companies in the states their usual day does not show: a reader who holds a part of it, one who sees no
 * amounts, a document of a company one does not hold, a list that does not come. What is not told is never said to be nothing.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { money, unavailable } from '../../testing/legal.mjs';

const wrong = () => { throw new Error('the list does not answer'); };
const AT = '/finance/consolidation/groups/3';
const word = (code, en) => ({ code, en, ar: en });
const COMPANIES = [{ id: 1, name: 'Invented One', currency: 'KWD' }, { id: 2, name: 'Invented Two', currency: 'AED' }];
const group = (over = {}) => ({ data: {
    id: 3, name: 'Invented group', name_ar: 'مجموعة', name_ar_given: null, head: COMPANIES[0], companies: COMPANIES, company_count: 2, holds_all: true, archived_at: null,
    opened_by: null, opened_at: null, may: { see_figures: true, prepare: true, export: true, lacks: [] }, governs: { structure: null, policy: null, chart: null },
    in_hand: { structure: null, policy: null, chart: null, entries: 0, entries_waiting: 0, matches_to_check: 0 },
    can_be_asked: { combined: { ready: true, missing: [] }, formal: { ready: true, missing: [] } }, one_company_twice: [], reports: [], ...over,
} });
const textOf = async (path, answers = {}) => {
    const page = await openPage(`/finance/consolidation/3${path}`, { answers: { [AT]: group(), ...answers }, otherwise: { data: [], meta: { total: 0, last_page: 1, counts: {} } } });
    const text = page.text().replace(/[\u2066-\u2069\u200e\u200f]/g, '').replace(/\s+/g, ' ');
    page.close();

    return text;
};

test('nothing is said to wait for nobody only where all that may wait was looked at', async () => {
    assert.match(await textOf(''), /Nothing waits for anybody/);

    const part = await textOf('', { [AT]: group({ holds_all: false, company_count: 5, in_hand: null, governs: null, can_be_asked: { combined: { ready: true, missing: [] }, formal: null } }) });
    assert.doesNotMatch(part, /Nothing waits for anybody/);
    assert.match(part, /What waits is shown to whoever holds every company/);

    const withoutAmounts = await textOf('', { [AT]: group({ may: { see_figures: false, prepare: false, lacks: [word('k', 'See costs')] } }) });
    assert.doesNotMatch(withoutAmounts, /Nothing waits for anybody/);
    assert.match(withoutAmounts, /are shown with the amounts alone/);
    assert.match(withoutAmounts, /it takes a permission for each/);
});

test('each matter that waits says what the first one says, not its number alone', async () => {
    const text = await textOf('', { [AT]: group({ in_hand: { structure: null, policy: null, chart: null, entries: 5, entries_waiting: 2, matches_to_check: 4 } }) });

    assert.match(text, /both sides stay in the figures/);
    assert.match(text, /2 of them are waiting for approval/);
});

test('whoever holds a part of the group reads beside the result for whom a formal one is', async () => {
    const run = { id: 9, kind: word('combined', 'Combined'), reach: word('all', 'All'), state: word('completed', 'Done'), period: { from: '2026-01-01', to: '2026-12-31' }, currency: 'KWD', is_over: true, is_complete: true, is_reconciled: true, asked_by: 'Sara', asked_at: '2026-12-31T09:00:00Z' };
    const text = await textOf('', { [AT]: group({ holds_all: false, company_count: 5, in_hand: null, governs: null, can_be_asked: { combined: { ready: true, missing: [] }, formal: null }, reports: [run] }), [`${AT}/reports/9`]: wrong });

    assert.match(text, /You hold 2 of its 5 companies/);
    assert.match(text, /A formal consolidation is for whoever holds every company/);
});

test('reports of one kind that do not come leave the choice of the kind', async () => {
    const text = await textOf('/reports?kind=formal', { [`${AT}/reports`]: wrong });

    assert.match(text, /Try again|Retry/i);
    assert.match(text, /Combined/);
});

test('a document of a company one does not hold is named as that, and not as one without a number', async () => {
    const match = { id: 1, digest: null, counts: false, needs_note: false, state: word('candidate', 'To check'), basis: word('reference', 'The same reference'), remarks: [], difference: null, decided_by: null,
        sold: { id: 11, name: 'INV/1', company: COMPANIES[0], kind: word('out_invoice', 'Invoice'), on: '2026-12-01', untaxed: money('10.000'), partner: null, reference: null }, bought: null };
    const text = await textOf('/matches', { [`${AT}/matches`]: { data: [match], meta: { total: 1, last_page: 1, counts: {} } } });

    assert.match(text, /INV\/1 ?A company you do not hold/);
    assert.doesNotMatch(text, /No number/);
});

const paper = (over) => ({ data: { id: 4, number: 2, effective_from: '2026-07-01', status: word('draft', 'Draft'), prepared_by: 'Sara', prepared_at: '2026-06-01T09:00:00Z', note: null, approval: null, decided_by: null, decided_at: null, decision_note: null,
    still_missing: [], may: { put_up: false, take_back: false, decide: false, change: false, drop: false }, currency: 'KWD', balances_rate: null, flows_rate: null, equity_rate: null, rate_source: null, period_alignment: null, minority_method: null, ...over } });

test('a version says from which day it is to hold in every state, whoever has the next step', async () => {
    const at = `${AT}/policies/4`;
    for (const [what, over] of Object.entries({
        'ready to be put up': { may: { put_up: true } },
        'something lacks': { still_missing: [word('x', 'A rate is missing.')], may: { put_up: true } },
        'waiting, and to be taken back': { status: word('waiting', 'Waiting'), may: { take_back: true } },
        'waiting for somebody else': { status: word('waiting', 'Waiting'), may: {} },
    })) assert.match(await textOf('/policies/4', { [at]: paper(over) }), /In force from.*?1 Jul 2026|In force from.*?Jul 1, 2026/, what);
});

const report = (over = {}) => ({ data: {
    id: 9, kind: word('formal', 'Formal'), reach: word('all', 'All'), state: word('completed', 'Done'), period: { from: '2026-01-01', to: '2026-12-31' }, currency: 'KWD', group: { name: 'Invented group', name_ar: 'مجموعة' },
    is_over: true, is_complete: false, is_reconciled: true, asked_by: 'Sara', asked_at: '2026-12-31T09:00:00Z', finished_at: null, chosen: [], chosen_ids: [], withheld: [], failure: null, lines: [], totals: [], owners: null, coverage: null, rates: [], digest: null,
    rests_on: { structure: null, policy: null, chart: null },
    companies: [
        { company: COMPANIES[0], currency: 'KWD', method: word('full', 'In full'), ownership: '100', counts: true, left_out: null, is_complete: true, accounts: null, dealings: null, reasons: [] },
        { company: COMPANIES[1], currency: 'AED', method: word('excluded', 'Left out'), ownership: null, counts: false, left_out: word('out', 'It left the group.'), is_complete: true, accounts: null, dealings: null, reasons: [] },
        { company: null, currency: 'USD', method: word('full', 'In full'), ownership: '60', counts: true, left_out: null, is_complete: false, accounts: null, dealings: null, reasons: [word('books', 'Its books were never read.')] },
    ],
    reconciliation: { measures: [], companies: [], lines: { state: word('agrees', 'Agrees'), off: 0, checked: 3 }, balance: { state: word('not_possible', 'Cannot be said'), reasons: [], assets: unavailable('data_not_available'), liabilities: money('5.000'), net_worth: money('7.000'), difference: unavailable('data_not_available') } },
    ...over,
} });

test('what a company lacks that the reader does not hold is named, and a company left out is not said to have no share stated', async () => {
    const text = await textOf('/reports/9?view=companies', { [`${AT}/reports/9`]: report() });

    assert.match(text, /A company you do not hold.*Its books were never read\./);
    assert.match(text, /It left the group\./);
    assert.doesNotMatch(text, /Not stated yet/);
});

test('a balance that could not be checked is not drawn as one that differs', async () => {
    const signs = async (balance) => {
        const page = await openPage('/finance/consolidation/3/reports/9?view=agreement', { answers: { [AT]: group(), [`${AT}/reports/9`]: balance }, otherwise: { data: [], meta: {} } });
        // The sign between the sides is drawn and not read aloud, so it is looked for where it stands.
        const found = page.all('span').filter((one) => one.props['aria-hidden'] === 'true').map((one) => one.own + one.children.map((child) => child.own).join(''));
        page.close();

        return found.join(' ');
    };
    assert.doesNotMatch(await signs(report()), /≠/);

    const differs = report();
    differs.data.reconciliation.balance.state = word('differs', 'Differs');
    assert.match(await signs(differs), /≠/);
});

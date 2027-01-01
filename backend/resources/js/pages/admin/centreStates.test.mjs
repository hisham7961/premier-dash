/* The second half of the settings in the states no walk meets: two things wrong at once, a list that does not answer, more than one page, somebody of the same name. */
import assert from 'node:assert/strict';
import test from 'node:test';
import { openPage } from '../../testing/openPage.mjs';

const wrong = () => { throw new Error('the list does not answer'); };
const NO_MORE = { otherwise: { data: [], meta: {} } };

const at = async (path, answers, look, over = {}) => {
    const page = await openPage(path, { answers, ...NO_MORE, ...over });
    try {
        return await look(page);
    } finally {
        page.close();
    }
};
const read = (path, answers, over) => at(path, answers, (page) => page.text().replace(/[\u2066-\u2069\u200e\u200f]/g, ''), over);

/* ── What is read from Odoo ── */

const step = (over) => ({ step_key: 'invoices', model: 'account.move', state: 'failing', last_success_at: null, seconds_since_success: null, coverage: null, unique_records: 4, consecutive_failures: 2,
    last_failure: { category: 'rights', title: { en: 'The key may not read this', ar: 'لا يحق للمفتاح قراءة هذا' }, fix: { en: 'Give the key the right to read invoices.', ar: 'امنح المفتاح حق قراءة الفواتير.' }, permanent: true }, ...over });
const sync = (data, meta = {}) => ({
    '/admin/sync/invoice-lines': { data: { state: 'whole', last_pass: null, expected: 4, held: 4, of_a_known_kind: 4, of_no_known_kind: 0, not_of_the_document: 0, no_down_payment_answer: 0, percent_allowed_unasked: 5 } },
    '/admin/sync/status': {
        data: { connection: { id: 4, name: 'Example account', is_active: true, health_state: 'healthy', health: null, api_key_days_remaining: null }, accounts: [{ id: 4, name: 'Example account', is_active: true }], steps: [step()], not_offered: [], recent_jobs: [],
            blocking: null, last_error: { message: 'Access was refused for invoices', exception: 'AccessError', stage: 'read', model: 'account.move' }, ...data },
        meta: { overall: 'failing', failed_steps: ['invoices'], stale_steps: [], stale_after_multiple: 3, ...meta },
    },
});

test('what the data sets were failing on is still told, with what to do, while a step of the setup stands before it', async () => {
    const blocking = { step_title: { en: 'Allow the host', ar: 'اسمح بالخادم' }, reason_text: { en: 'The address is not allowed yet.', ar: 'العنوان غير مسموح بعد.' } };
    const text = await read('/admin/sync', sync({ blocking }));

    assert.match(text, /Allow the host/);
    assert.match(text, /Give the key the right to read invoices\./);
    assert.match(text, /Access was refused for invoices/);
});

test('a run that has not begun yet says that it waits', async () => {
    const run = (status) => ({ id: 1, mode: 'incremental', status, steps_done: 0, steps_total: 9, steps_failed: 0, pages_processed: 0, records_read: 0, records_inserted: 0, records_updated: 0, records_skipped: 0 });

    assert.match(await read('/admin/sync', sync({ active_run: run('queued') })), /Queued/);
    assert.doesNotMatch(await read('/admin/sync', sync({ active_run: run('running') })), /Queued/);
});

const NEVER = /No verification has been run yet/;

test('a comparison with Odoo that does not answer is not one that was never made', async () => {
    const text = await read('/admin/sync', { ...sync({}), '/admin/sync/completeness': wrong });
    const never = await read('/admin/sync', { ...sync({}), '/admin/sync/completeness': { data: [], meta: {} } });

    assert.match(text, /Try again/);
    assert.doesNotMatch(never, /Try again/);
    assert.match(never, NEVER);
    assert.doesNotMatch(text, NEVER);
});

/* ── The comparison of the figures ── */

const comparison = (run, rows = [], meta = {}) => ({
    '/admin/reconciliation': {
        data: { account: { id: 4, name: 'Example account', is_active: true }, accounts: [{ id: 4, name: 'Example account', is_active: true, companies: [{ id: 1, name: 'First Trading' }] }], measures: [{ key: 'receivables', label: 'Receivables', label_ar: 'الذمم', unit: 'money' }],
            summary: {}, rows, run: { id: 2, state: 'complete', from: '2026-01-01', to: '2026-11-30', units_total: 4, units_done: 4, source_reads: 9, passes: 1, finished_at: '2026-12-01T09:00:00Z', ...run } },
        meta: { note: 'Read from both sides on the same day.', ...meta },
    },
});

test('a comparison that ended with nothing in it says why it ended', async () => {
    assert.match(await read('/admin/reconciliation', comparison({ state: 'failed', note: 'The account stopped answering.' })), /The account stopped answering\./);
});

test('amounts that are withheld say why where both sides agree as well', async () => {
    const row = { measure: 'receivables', company_id: 1, company_name: 'First Trading', period_start: '2026-11-01', odoo_value: null, mirror_value: null, difference: null, currency: 'KWD', status: 'agrees', withheld_because: { en: 'Your role does not read balances.', ar: 'دورك لا يقرأ الأرصدة.' } };

    assert.match(await read('/admin/reconciliation', comparison({}, [row])), /Your role does not read balances\./);
});

test('a comparison can be asked for while the last one does not come, by whoever may run one and by nobody else', async () => {
    const wrong = () => { throw new Error('the comparison does not answer'); };
    const open = (permissions) => openPage('/admin/reconciliation', { answers: { '/admin/reconciliation': wrong, 'POST /admin/reconciliation/run': { data: {} } }, otherwise: { data: [], meta: {} }, permissions,
        companies: [{ id: 1, name: 'First Trading', odoo_connection: { id: 4, name: 'Example account' } }] });

    const page = await open(['admin.view', 'admin.view_sync_health', 'admin.run_sync']);
    assert.match(page.text(), /Try again|Retry/i);
    await page.click('Run a comparison');
    assert.match(page.text(), /Example account/, 'the question names the account');
    await page.click('Run a comparison');
    assert.deepEqual(page.asked.filter(({ method }) => method === 'POST').map(({ path, body }) => [path, body]), [['/admin/reconciliation/run', { connection_id: 4, confirm: true }]]);
    page.close();

    const other = await open(['admin.view', 'admin.view_sync_health']);
    assert.doesNotMatch(other.text(), /Run a comparison/);
    other.close();
});

/* ── The quality of the data ── */

const report = (data) => ({ '/admin/data-quality': { data: { confirmed: [], warnings: [], unknowns: [], healthy: [], severities: {}, scope: null, ...data }, meta: {} } });

test('that no fault was confirmed is not said alone where checks reached no verdict', async () => {
    const quality = (unknowns) => read('/admin/data-quality', report({
        counts: { confirmed: 0, warnings: 0, unknowns, healthy: 3 }, methodology: { checks_run: 5, conditions_total: 5, unknown_coverage: { en: 'Two conditions could not be judged.', ar: 'تعذّر الحكم على حالتين.' } },
    }));
    const times = (text) => text.split('Two conditions could not be judged.').length - 1;

    assert.equal(times(await quality(2)), times(await quality(0)) + 1);
});

test('findings of one cause that are put right on different pages lead each to its own', async () => {
    const one = (n) => ({ check: 'tax_agreement', state: 'warning', severity: 'medium', company_id: 1, connection_id: 4, title: { en: `Entity ${n}: the amounts do not agree`, ar: `الكيان ${n}: المبالغ لا تتطابق` }, detail: { en: `Detail ${n}`, ar: `تفصيل ${n}` },
        evidence: { apart: `${n}.000 KWD` }, affected_figures: [], link: `/legal/risks?entity=${n}`, last_verified_at: null });
    const answers = report({ warnings: [1, 2, 3].map(one), counts: { confirmed: 0, warnings: 3, unknowns: 0, healthy: 0 }, methodology: { checks_run: 5, conditions_total: 5 } });

    await at('/admin/data-quality', answers, async (page) => {
        await page.click('Warnings 3');
        const ways = page.all('a').map((link) => link.props.href ?? '').filter((href) => href.startsWith('/legal/risks?entity='));
        assert.deepEqual(ways, [1, 2, 3].map((n) => `/legal/risks?entity=${n}`));
    });
});

/* ── The accounts, and what answers questions ── */

test('accounts can be looked for while their list does not answer, and an empty list names its company', async () => {
    const answers = { '/admin/expense-categories': wrong };
    assert.match(await read('/admin/accounts', answers), /Discover/);

    const empty = { '/admin/expense-categories': { data: { company_name: 'First Trading', accounts: [] }, meta: { categories: [], unclassified: 0 } } };
    assert.match(await read('/admin/accounts', empty), /First Trading: No expense accounts/);
});

const ai = (over) => ({ '/ai/status': { data: {
    ready: true, blockers: [], gateway: { configured: true, enabled: true, connection_checked: true, generation_verified: true, on_private_network: true, address: 'http://gateway.example', key: 'sk' },
    privacy: { protected: true, explained: 'Names leave as references.', hosted_ceiling: 'internal' }, providers: [], models: [], profiles: [], budgets: [], ...over,
} } });

test('every limit says what is left of it and what of it nobody priced, and not only the closest', async () => {
    const budget = (over) => ({ scope: 'global', period: 'monthly', limit: '100.000000', committed: '90.000000', remaining: '10.000000', fraction: '0.9', warn: true, unmeasured: '0.000000', ...over });
    const text = await read('/admin/ai', ai({ budgets: [budget(), budget({ scope: 'user', period: 'daily', limit: '20.000000', committed: '3.000000', remaining: '17.000000', fraction: '0.15', warn: false, unmeasured: '1.250000' })] }));

    assert.match(text, /Left\s+17\.00 USD/);
    assert.match(text, /Of which unpriced\s+1\.25 USD/);
});

test('the window of a model names the model it changes', async () => {
    const model = { id: 3, gateway_name: 'example-large', name_en: 'Large', name_ar: 'كبير', provider: 'example', enabled: true, listed: true, generation_verified: true, price_known: true, supports_tools: true, supports_transcription: false, supports_web_search: false };

    await at('/admin/ai', ai({ models: [model] }), async (page) => {
        const before = page.text().split('example-large').length;
        await page.fire(page.all('button').find((one) => one.props['aria-label'] === 'Edit: example-large'), 'click');
        assert.ok(page.all('dialog').some((one) => one.text().includes('example-large')) || page.text().split('example-large').length > before);
    });
});

test('what may leave stands open where each provider receives what it was approved for', async () => {
    await at('/admin/ai', ai({ privacy: { protected: false, explained: 'As approved.', hosted_ceiling: 'confidential' } }), (page) => {
        const part = page.all('details').find((one) => one.text().includes('In approved mode each provider'));
        assert.ok(part && part.props.open !== undefined && part.props.open !== false, 'the warning is folded away');
    });
});

/* ── The log, the runs, the faults and the files ── */

test('a question to the log that fails leaves what it was narrowed by', async () => {
    await at('/admin/audit', { '/admin/audit-log': wrong }, (page) => {
        assert.match(page.text(), /Try again/);
        assert.ok(page.all('input').filter((one) => one.props.type === 'date').length === 2, 'the days it is narrowed by are gone');
    });
});

test('runs that do not come are not runs that were never made', async () => {
    const overview = { data: [], corpus: { cases: 12, exported: true, sample_sizes: {} }, versions: {}, measures: [], categories: [], halves: {}, failures: [], models: [], running: 0 };
    const page = (runs) => read('/admin/benchmarks', { '/ai/benchmarks': overview, '/ai/benchmarks/history': runs });

    assert.doesNotMatch(await page(wrong), /Nothing has been benchmarked/);
    assert.match(await page({ runs: [] }), /Nothing has been benchmarked/);
});

test('nothing is broken is said only where nothing is open', async () => {
    const fault = { id: 1, title: 'Example fault', surface: 'web', state: 'open', has_regressed: true, occurrences: 2, affected_users: 1, last_seen_at: '2026-12-22T08:00:00Z', first_seen_at: '2026-12-01T08:00:00Z' };
    const page = (data, open) => read('/admin/errors', { '/admin/errors': { data, meta: { open_total: open, regressed_total: data.length, states: ['open', 'resolved'], surfaces: ['web'] } } });

    assert.doesNotMatch(await page([fault], 1), /Nothing is broken/);
    assert.match(await page([], 0), /Nothing is broken/);
});

test('that every file was decided on is not said of one page of several', async () => {
    const file = { id: 1, finding: 'Example.Test', name: 'sheet.xlsx', bytes: 2048, place: { name: 'A question', name_ar: 'سؤال' }, found_at: '2026-12-20T08:00:00Z', brought_by: 'Example colleague', brought_at: '2026-12-20T08:00:00Z', standing: { key: 'kept', name: 'Kept', name_ar: 'محفوظ' }, may: {}, why_not_destroyed: [] };
    const page = (total) => read('/admin/files', { '/admin/files': { data: [file], meta: { total, per_page: 1, current_page: 1, last_page: total, words: { least: 10 }, scanner: { state: { key: 'answering', name: 'Answering', name_ar: 'يجيب', text: 'It looks.', text_ar: 'يفحص.' }, waiting: 0 } } } });

    assert.match(await page(1), /Every file has been decided on/);
    assert.doesNotMatch(await page(3), /Every file has been decided on/);
});

/* ── Letting somebody back in, and the limits of stock ── */

test('who is let back in is named with what they sign in as, in the list and in the window', async () => {
    const one = (over) => ({ id: 5, account: { id: 9, name: 'Example colleague', signs_in_as: 'colleague.two' }, state: { code: 'waiting', en: 'Waits', ar: 'بانتظار' }, is_open: true, opened_by: 'Example administrator', opened_at: '2026-12-22T08:00:00Z', stands_until: '2026-12-23T08:00:00Z', ended_at: null, ...over });
    const answers = (row) => ({ '/admin/recoveries': { data: [row], meta: { total: 1, per_page: 25, has_second_factor: true, others_who_can: 3, terms: { wait_minutes: 60, wait_minutes_privileged: 120, may_change: false, least: {} }, words: { least: 10 }, options: { methods: [], channels: [], passwords: [], password_modes: [] } } } });

    assert.match(await read('/admin/recoveries', answers(one())), /colleague\.two/);
    assert.match(await read('/admin/recoveries', answers(one({ ended_at: '2026-12-22T08:30:00Z', is_open: false }))), /colleague\.two/);
});

test('a limit can be added while the list of them does not answer, and its window says for which company it is', async () => {
    assert.match(await read('/admin/thresholds', { '/admin/thresholds': wrong }), /Add a threshold/);

    const limit = (id, company) => ({ id, scope: 'product', company_id: id, company, product_id: 8, product: { name: 'Example rice', sku: 'R-1' }, product_brand_id: null, low_stock_qty: '5', expiry_warning_days: null, priority: 100, is_active: true });
    await at('/admin/thresholds', { '/admin/thresholds': { data: [limit(1, 'First Trading'), limit(2, 'Second Trading')], meta: {} } }, async (page) => {
        await page.fire(page.all('button').filter((one) => one.text() === 'Delete')[1], 'click');
        assert.match(page.text(), /Delete: Example rice \(R-1\).{0,3} Second Trading/);
    });
});

/* ── A conversation that began with a file ── */

test('a conversation that holds a file and no question can be taken away', async () => {
    const empty = { id: 6, title: null, message_count: 0, last_message_at: null };
    await at('/assistant?conversation=6', {
        '/ai/status': { data: { ready: true, blockers: [] } }, '/ai/capabilities': { data: { attachments: { accepted_extensions: [] } } },
        '/ai/conversations': { data: [empty], meta: { kept_days: null } }, '/ai/conversations/6': { data: { ...empty, messages: [], attachments: [] }, meta: { withheld: 0 } },
    }, (page) => assert.ok(page.all('button').some((one) => one.text() === 'Delete conversation' || /^Delete/.test(one.text())), page.text()));
});

/*
 * The risk register and one risk's own page, opened and read.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { estimate, legalEntities, money, unavailable } from '../../testing/legal.mjs';

const range = (low, high) => ({ state: 'range', value: null, low, high, currency: 'KWD', decimals: 3, basis: 'From a rule.', basis_ar: 'من قاعدة.' });

const penalty = (over = {}) => ({
    figure: estimate('736.000'), amount: '736.000000', low: '736.000000', high: '736.000000', currency: 'KWD', basis: 'expected',
    is_band: false, is_imposed: false, exclusivity_group: null, unavailable_reason: null, ...over,
});

const risk = (over = {}) => ({
    id: 2, legal_entity_id: 1, jurisdiction_id: 1, jurisdiction: 'Kuwait', jurisdiction_ar: 'الكويت',
    title: 'Tax was paid short', title_ar: 'سُدِّدت الضريبة ناقصة 5%', description: 'By one line.', description_ar: 'بسطر واحد فيه 5% من الدخل.', masked: false,
    severity: 'high', likelihood: 'likely', confidence: '0.5700', determination: 'established', provenance: 'observed', is_proposal: false, is_settled: true,
    attested_by: 'Owner', attested_at: '2026-12-20T09:00:00Z', determining_document: null,
    legal_rule_version_id: null, rule_title: null, rule_title_ar: null, source_locator: null, legal_obligation_id: null,
    penalty: penalty(), penalty_rule: null, financial_impact: null, exposure_withheld: false,
    detected_on: '2026-11-21', statutory_deadline: '2027-01-15', is_overdue: false, remediation_state: 'open', is_closed: false,
    responsible: null, responsible_user_id: null, closed_at: null, evidence_count: 1, ...over,
});

const critical = risk({
    id: 1, title: 'The return was filed late', title_ar: 'قُدِّم الإقرار متأخراً', severity: 'critical', likelihood: 'almost_certain', determination: 'determined',
    penalty: penalty({ figure: money('4500.000'), basis: 'actual', is_imposed: true }), statutory_deadline: '2026-12-10', is_overdue: true,
});

const register = (rows, meta = {}) => ({
    data: rows,
    meta: { count: rows.length, proposals: 0, may_read_financial_exposure: true, may_read_parties: true, always_shown: [critical], critical_elsewhere: [], note: 'Three claims.', note_ar: 'ثلاث دعاوى.', ...meta },
});

const exposure = (over = {}) => ({
    data: {
        currency: 'KWD', potential: range('5856.000', '7792.000'), imposed: money('4500.000'), by_jurisdiction: [], counted: 16,
        excluded: { unverified: 1, closed: 4, no_amount: { no_rate_rule_in_force: 1, not_recorded: 2 }, mutually_exclusive: [] },
        may_read_financial_exposure: true, caveat: 'Potential is not a liability.', caveat_ar: 'المحتمل ليس التزاماً.', ...over,
    },
});

const cell = (severity, axis, count, over = {}) => ({
    severity, axis, count, proposed: 0, overdue: 0, proposed_overdue: 0, settled: 0,
    filter: { severity, likelihood: axis, detected_from: '2000-01-01', detected_to: '2026-12-22', open: 1 }, ...over,
});

const grid = (cells = [cell('high', 'likely', 2), cell('low', 'unlikely', 0, { proposed: 1 })]) => ({
    data: {
        severities: ['critical', 'high', 'medium', 'low', 'none'],
        axis_values: ['almost_certain', 'likely', 'possible', 'unlikely', 'rare'].map((key) => ({ key })),
        cells, counted: 16, proposed: 1, overdue: 1, proposed_overdue: 0, note: 'Blank is not nought.', note_ar: 'الفراغ ليس صفراً.',
    },
});

const forecast = (over = {}) => ({
    data: {
        projection: { available: false, reason: 'At least 4 months are needed, and this has 2.', reason_ar: 'المطلوب 4 أشهر على الأقل.' },
        exposure_withheld: false, series: { '2026-09': '100.000000', '2026-11': '300.000000' }, currency: 'KWD', currency_decimals: 3,
        unavailable_reason: null, banded_buckets: [], unpriceable: 0, rules: [], caveat: 'Arithmetic.', caveat_ar: 'حساب.', ...over,
    },
});

const answers = (over = {}) => ({
    '/legal/entities': legalEntities(),
    '/legal/entities/1/risks': register([critical, risk()]),
    '/legal/entities/1/penalty-exposure': exposure(),
    '/legal/entities/1/risk-heatmap': grid(),
    '/legal/entities/1/penalty-forecast': forecast(),
    ...over,
});

/** Opens a page with these answers, reads it, and closes it. */
async function read(path, given, options = {}, look = () => {}) {
    const page = await openPage(path, { ...options, answers: given });
    try {
        await look(page);

        return page.text();
    } finally {
        page.close();
    }
}

const last = (page, path) => page.asked.filter((request) => request.path === path).at(-1);

/* ── The register ─────────────────────────────────────────────────────────────────────── */

test('what may be charged is a range, what is owed stands apart, and what was left out is said', async () => {
    const text = await read('/legal/risks', answers());

    assert.match(text, /Penalties that may be charged\n5,856\.000 KWD to 7,792\.000 KWD/);
    assert.match(text, /Imposed or agreed\n4,500\.000 ?KWD/);
    assert.match(text, /16 open risks looked at\. No approved rule states the penalty for 1 of them\. Nobody has recorded an amount for 2 of them\. 1 left out until somebody confirms it\. 4 closed ones left out\./);
    assert.ok(!/1[02],[0-9]{3}\.000/.test(text), 'the two were added together');
});

test('penalties only one of which can be charged are shown side by side, and which applies is not guessed', async () => {
    const group = {
        group: 'withholding', because: 'undecided', governing_risk_id: null,
        alternatives: [
            { risk_id: 4, title: 'A fixed amount', title_ar: 'مبلغ ثابت', masked: false, penalty: estimate('300.000') },
            { risk_id: 5, title: 'A share of the tax', title_ar: 'نسبة من الضريبة', masked: false, penalty: estimate('736.000') },
        ],
    };
    const text = await read('/legal/risks', answers({ '/legal/entities/1/penalty-exposure': exposure({ excluded: { unverified: 0, closed: 0, no_amount: {}, mutually_exclusive: [group] } }) }));

    assert.match(text, /Penalties that exclude each other\nNobody has decided which one applies/);
    assert.match(text, /A fixed amount ?300\.000 ?KWD/);
    assert.ok(!text.includes('1,036.000'), 'alternatives were added');
});

test('a critical breach stays at the top of a register filtered to something else', async () => {
    const text = await read('/legal/risks?severity=low&show=closed', answers({ '/legal/entities/1/risks': register([]) }), {}, (page) => {
        const { query } = last(page, '/legal/entities/1/risks');
        assert.equal(query.get('severity'), 'low');
        assert.equal(query.get('open'), '0');
    });

    assert.match(text, /Critical and confirmed\n4,500\.000 ?KWD ?Imposed by an authority ?\n?The return was filed late\nLegal deadline ?Dec 10, 2026\n?12 days ago\nAlways shown, whatever is chosen below\./);
    assert.match(text, /No recorded risk matches these filters\./);
});

test('another entity’s critical breach is named, and one press opens it', async () => {
    const elsewhere = [{ legal_entity_id: 2, legal_entity: 'Second Trading', legal_entity_ar: 'الثانية للتجارة', count: 1 }];
    const given = answers({ '/legal/entities': legalEntities({}, { name: 'Second Trading' }), '/legal/entities/1/risks': register([risk()], { always_shown: [], critical_elsewhere: elsewhere }) });
    for (const at of ['risks', 'penalty-exposure', 'risk-heatmap', 'penalty-forecast']) given[`/legal/entities/2/${at}`] = given[`/legal/entities/1/${at}`];

    await read('/legal/risks', given, {}, async (page) => {
        assert.match(page.text(), /Second Trading has 1 as well\./);
        await page.click('Open Second Trading');
        assert.ok(last(page, '/legal/entities/2/risks'), 'the other entity was not opened');
    });

    // An entity in whose register nothing was ever written still says so of the other one.
    given['/legal/entities/1/risks'] = register([], { always_shown: [], critical_elsewhere: elsewhere });
    assert.match(await read('/legal/risks', given), /Second Trading has 1 as well\.[^]*Nothing has been recorded for this entity yet/);
});

test('a cell of the grid opens the risks it counted, and an empty one is not a nought', async () => {
    await read('/legal/risks?show=closed', answers(), {}, async (page) => {
        const text = page.text();
        assert.match(text, /High\nNothing recorded\n2\nNothing recorded/);
        assert.match(text, /1 proposed/);

        await page.click('High, Likely, 2');
        const { query } = last(page, '/legal/entities/1/risks');
        assert.deepEqual([query.get('severity'), query.get('likelihood'), query.get('open')], ['high', 'likely', '1']);
    });
});

test('a reader without the money sees that it is withheld, everywhere it would have stood', async () => {
    const hidden = (one) => ({ ...one, penalty: null, exposure_withheld: true, title: null, title_ar: null, masked: true });
    const none = unavailable('not_permitted');
    const text = await read('/legal/risks', answers({
        '/legal/entities/1/risks': register([hidden(risk())], { may_read_financial_exposure: false, may_read_parties: false, always_shown: [hidden(critical)] }),
        '/legal/entities/1/penalty-exposure': exposure({
            potential: none, imposed: none, may_read_financial_exposure: false,
            excluded: { unverified: 0, closed: 0, no_amount: {}, mutually_exclusive: [{ group: 'lateness', because: 'undecided', governing_risk_id: null, alternatives: [{ risk_id: 4, title: null, title_ar: null, masked: true, penalty: null }] }] },
        }),
    }), { permissions: ['legal.view'] });

    assert.match(text, /Open risks\n16\nPenalty amounts are withheld\. Your role does not include the financial exposure\./);
    assert.match(text, /Title withheld/);
    assert.match(text, /\nWithheld\n/);
    assert.ok(!/KWD|Not worked out|If penalties keep arriving/.test(text), 'a figure, or a word that reads as one');
    assert.ok(!text.includes('Penalties that exclude each other'), 'how amounts come together, to somebody who sees none');
    assert.ok(!text.includes('Record a risk'), 'a button that would be refused');
});

test('the forecast says why there is none, in the reader’s language', async () => {
    assert.match(await read('/legal/risks', answers()), /At least 4 months are needed, and this has 2\./);
    assert.match(await read('/legal/risks', answers(), { locale: 'ar' }), /المطلوب 4 أشهر على الأقل\./);
});

test('a month in which nothing was found is a gap in the line and never a nought', async () => {
    const projection = { available: true, method: 'naive', points: [{ bucket: '2026-12-01', value: '300.000', lower: '100.000', upper: '500.000' }], considered: [], methodology: 'As before.', methodology_ar: 'كما سبق.' };
    const text = await read('/legal/risks', answers({ '/legal/entities/1/penalty-forecast': forecast({ projection }) }));

    assert.match(text, /Sep 0?1, 2026\n100\.000 KWD\nMeasured\nOct 0?1, 2026\n—\nMeasured\nNov 0?1, 2026\n300\.000 KWD/);
});

test('in Arabic every figure keeps its own direction and nothing is left in English', async () => {
    const text = await read('/legal/risks', answers(), { locale: 'ar' }, (page) => assert.deepEqual(page.driftingFigures(), []));

    assert.match(text, /غرامات قد تُفرض/);
    const ours = text.replace(/First Trading( Company W\.L\.L\.)?/g, '');
    assert.ok(!/[a-z]{4,}/.test(ours), `left in English: ${ours.match(/[a-z]{4,}[^\n]*/)}`);
});

test('recording a risk sends what was typed, as a plain figure, and nothing that was not', async () => {
    const given = answers({
        '/legal/jurisdictions': { data: [{ id: 1, name: 'Kuwait', name_ar: 'الكويت', parent: null }] },
        '/legal/tasks/people': { data: [{ id: 9, name: 'Reviewer' }] },
        'POST /legal/entities/1/risks': ({ body }) => (body.severity !== 'none' ? { data: risk() } : new Response(JSON.stringify({
            error: 'unprocessable', problems: ['unknown:severity'], details: [{ code: 'unknown:severity', en: 'Choose how serious it is.', ar: 'اختر درجة الخطورة.' }],
        }), { status: 422 })),
    });

    await read('/legal/risks', given, {}, async (page) => {
        await page.click('Record a risk');
        await page.fill('Title (In English)', 'Paid late');
        await page.fill('Title (In Arabic)', 'سداد متأخر');
        await page.fill('Is the penalty known?', 'confirmed');
        await page.fill('Penalty', '١٬٢٥٠٫٥');
        await page.click('Record it');
        // Said by the form itself, before anything is sent.
        assert.match(page.text(), /Still needed: What is wrong, or may be, How serious it is, How likely it is\./);
        assert.ok(!page.asked.some(({ method }) => method === 'POST'), 'a risk nobody finished was sent');

        await page.fill('What is wrong, or may be (In English)', 'The October tax was paid after the last day.');
        await page.fill('How likely it is', 'likely');
        // And what the server refuses is still said where it was typed.
        await page.fill('How serious it is', 'none');
        await page.click('Record it');
        assert.match(page.text(), /Choose how serious it is\./);

        await page.fill('How serious it is', 'high');
        await page.click('Record it');
        const { body } = page.asked.filter(({ method }) => method === 'POST').at(-1);
        assert.deepEqual(body, {
            title: 'Paid late', title_ar: 'سداد متأخر', description: 'The October tax was paid after the last day.', severity: 'high', likelihood: 'likely',
            provenance: 'observed', detected_on: body.detected_on,
            penalty_basis: 'confirmed', penalty_amount: '1250.5', penalty_currency: 'KWD',
        });
        assert.ok(!page.text().includes('Record it'), 'the form is still open');
    });
});

/* ── One risk ─────────────────────────────────────────────────────────────────────────── */

const closure = (over = {}) => ({
    state: 'not_asked', approval_id: null, payload_digest: null, close_as: null, note: null, note_withheld: false, evidence: null, moved: null,
    asked_by: null, asked_at: null, decided_by: null, decided_at: null, decision_note: null, expires_at: null, you_asked: false, may_decide: false, ...over,
});

const fine = (over = {}) => ({
    standing: null, waiting: null, earlier: [], left: null, payments: [], withheld: false, may: { record: true, pay: false, loosen: false, put_on_its_tax: false }, ...over,
});

const one = (over = {}) => ({
    data: {
        ...risk(), obligation: null, fine: fine(), tied_papers: [], applicability: { rule: null, answer: null, on: null, on_because: null, checked_at: null, trace: null, missing: [], asks: [], may_change: false }, citations: [], remediation_plan: null, closure_note: null, required_closure_documents: ['filing_receipt'],
        evidence: [{ id: 3, kind: 'calculation', reference: 'WORKING-3', description: 'Line by line.', masked: false, provenance: 'observed', recorded_at: '2026-12-20T09:00:00Z', recorded_by: 'Owner', document: null, content_digest: null, affects: [] }],
        corrective_actions: [], cases: [], closure: closure(), may_move_to: ['in_hand', 'awaiting_review', 'accepted', 'withdrawn'], may_promote_to: ['determined'], ...over,
    },
    meta: { may_read_financial_exposure: true, may_read_parties: true },
});

const onePage = (over = {}, more = {}) => ({
    '/legal/entities': legalEntities(),
    '/legal/entities/1/risks/2': one(over),
    '/legal/entities/1/risks/2/history': { data: [{ id: 1, action: 'legal.risk_promoted', actor_name: 'Owner', changes: { determination: { from: 'possible', to: 'established' } }, at: '2026-12-20T09:00:00Z' }] },
    '/legal/entities/1/risks/2/penalty-estimates': { data: [], meta: {} },
    ...more,
});

test('one risk says what it costs, by when, who confirmed it and what was done to it', async () => {
    const text = await read('/legal/risks/2', onePage());

    assert.match(text, /Tax was paid short/);
    assert.match(text, /Penalty\n736\.000 ?KWD ?Estimate/);
    assert.match(text, /Found\nNov 21, 2026\nLegal deadline\nJan 15, 2027\nLegal deadline In 24 days/);
    assert.match(text, /Certainty of the facts\n57%/);
    assert.match(text, /Confirmed\nOwner, on Dec 20, 2026/);
    assert.match(text, /Standing of a risk changed: Confirmed \(was Possible\)/);
    assert.match(text, /Still needed on file: Filing receipt\./);
});

test('a risk nobody has priced says so and offers a rule, and one an authority priced does not', async () => {
    const unpriced = await read('/legal/risks/2', onePage({ penalty: penalty({ figure: unavailable('not_yet_measured'), amount: null, low: null, high: null, currency: null, basis: null }) }));
    assert.match(unpriced, /Correct or complete\nWork it out from a rule\n[^]*?Penalty\nNot worked out\n[^]*?Legal deadline In 24 days[^]*?Nobody has recorded an amount for it\./);

    const imposed = await read('/legal/risks/2', onePage({ penalty: penalty({ figure: money('90.000'), basis: 'actual', is_imposed: true }) }));
    assert.match(imposed, /Penalty: Imposed by an authority\n90\.000 ?KWD/);
    assert.ok(!imposed.includes('Work it out from a rule'));
});

test('a rule’s charge is said in words, and only what it needs is asked and sent', async () => {
    const rules = {
        data: {
            governed_on: '2026-11-21', governed_by: 'the_day_it_was_found', contested: [],
            rules: [{
                rule_version_id: 14, title: 'Tax paid late', title_ar: 'سداد متأخر', applies: 'yes', waiting_for: [], problems: [],
                terms: { charge: 'percentage', amount: null, percentage: '2', per: 'month', cap: null, amount_figure: null, cap_figure: null, charged_on_label: 'the tax not paid', charged_on_label_ar: 'الضريبة غير المسددة' },
                needs: { base: true, dates: true, times: false },
            }],
        },
    };
    const given = onePage({}, { '/legal/entities/1/risks/2/penalty-rules': rules, 'POST /legal/entities/1/risks/2/penalty-estimates': { data: {} } });

    await read('/legal/risks/2', given, {}, async (page) => {
        await page.click('Work it out from a rule');
        await page.fill('Rule', '14');
        assert.match(page.text(), /2% of the tax not paid for each month/);
        assert.ok(!page.text().includes('How many times it happened'));

        await page.fill('It was due on', '2026-10-30');
        await page.fill('Rule', '14');
        await page.fill('Amount of the tax not paid', '18,400');
        await page.click('Work it out');
        const { body } = page.asked.filter(({ method }) => method === 'POST').at(-1);
        assert.equal(last(page, '/legal/entities/1/risks/2/penalty-rules').query.get('late_from'), '2026-10-30', 'another day may have another rule');
        assert.deepEqual({ ...body, late_until: null }, { late_from: '2026-10-30', legal_rule_version_id: '14', late_until: null, base_amount: '18400', base_currency: 'KWD' });
    });
});

test('closing takes a second person: the one who asked waits, and the other answers what they saw', async () => {
    const waiting = { state: 'waiting', approval_id: 52, payload_digest: 'd'.repeat(64), close_as: 'resolved', note: 'It is paid.', asked_by: 'Owner', asked_at: '2026-12-21T09:00:00Z' };

    const mine = await read('/legal/risks/2', onePage({ closure: closure({ ...waiting, you_asked: true }) }));
    assert.match(mine, /Owner asked on Dec 21, 2026, 12:00 to close it as "Resolved"\. It is waiting for a second person\.\nIt is paid\.\nYou asked, so somebody else has to answer\./);
    assert.ok(!mine.includes('Agree to close it'));

    await read('/legal/risks/2', onePage({ closure: closure({ ...waiting, may_decide: true }) }, { 'POST /legal/approvals/52/approval': { data: {} } }), {}, async (page) => {
        await page.click('Agree to close it');
        assert.deepEqual(page.asked.find(({ method }) => method === 'POST').body, { seen_digest: 'd'.repeat(64) });
    });
});

test('an agreement the evidence has moved past closes nothing, and says so', async () => {
    const approved = { state: 'approved', approval_id: 52, close_as: 'resolved', decided_by: 'Second', decided_at: '2026-12-21T09:00:00Z', expires_at: '2026-12-28T09:00:00Z' };

    const moved = await read('/legal/risks/2', onePage({ closure: closure({ ...approved, moved: 'evidence' }) }));
    assert.match(moved, /The evidence has changed since, so the answer no longer covers it\. Ask again\./);
    assert.ok(!/\nClose it\n/.test(moved), 'offers to close on an answer that no longer holds');

    await read('/legal/risks/2', onePage({ closure: closure(approved) }, { 'POST /legal/entities/1/risks/2/closure': { data: {} } }), {}, async (page) => {
        await page.click('Close it');
        assert.deepEqual(page.asked.find(({ method }) => method === 'POST').body, { approval_id: 52 });
    });
});

test('a reader who may not write is offered no act, and a withheld amount is not a missing one', async () => {
    const mayNothing = { record: false, pay: false, loosen: false, put_on_its_tax: false };
    const text = await read('/legal/risks/2', onePage({ penalty: null, exposure_withheld: true, fine: fine({ withheld: true, may: mayNothing }), title: null, title_ar: null, description: null, description_ar: null, masked: true }), { permissions: ['legal.view'] });

    assert.match(text, /Penalty\nWithheld\n[^]*?Legal deadline In 24 days[^]*?Penalty amounts are withheld\./);
    for (const act of ['Add evidence', 'Give somebody a task', 'Ask to close it', 'Work it out from a rule', 'Record an authority']) assert.ok(!text.includes(act), act);
});

test('a risk of another entity is not here, and that is not called a fault', async () => {
    const text = await read('/legal/risks/2', { ...onePage(), '/legal/entities/1/risks/2': () => new Response('{}', { status: 404 }) });

    assert.match(text, /This risk is not here\nIt may belong to another legal entity/);
});

test('whoever chooses another company beside a record comes to that company’s register, and the record is not asked for there', async () => {
    const link = (company) => [{ id: company, company_id: company, company_name: 'Books', link_state: 'verified' }];
    const rows = legalEntities({ company_links: link(1) }, { name: 'Second Trading', company_links: link(2) });
    const given = onePage({}, answers({
        ...Object.fromEntries(['risks', 'penalty-exposure', 'penalty-forecast', 'risk-heatmap'].map((what) => [`/legal/entities/2/${what}`, answers()[`/legal/entities/1/${what}`]])),
        '/legal/entities': ({ query }) => query.getAll('companies[]').join() === '2' ? { ...rows, data: [rows.data[1]] } : rows,
        '/legal/entities/1/risks/2': one(),
        '/legal/entities/1/risks/2/history': { data: [], meta: {} },
        '/legal/entities/1/risks/2/penalty-estimates': { data: [], meta: {} },
    }));

    await read('/legal/risks/2?entity=1', given, { companies: [1, 2].map((id) => ({ id, name: `Company ${id}`, display_name: `Company ${id}`, is_active: true })) }, async (page) => {
        await page.choose([2]);
        assert.equal(page.where().path, '/legal/risks');
        assert.equal(page.where().query.back, undefined);
        assert.ok(page.asked.some(({ path }) => path === '/legal/entities/2/risks'));
        assert.ok(!page.asked.some(({ path }) => path.startsWith('/legal/entities/2/risks/2')));
    });
});

test('an amount that is not known says why, for the whole register and for a place of it, each reason once', async () => {
    const because = (what) => unavailable('data_not_available', `Nobody kept ${what}.`, `لم يُحفظ ${what}.`);
    const text = await read('/legal/risks', answers({
        '/legal/entities/1/penalty-exposure': exposure({
            imposed: because('the demands'),
            by_jurisdiction: [
                { jurisdiction_id: 1, jurisdiction: 'Kuwait', jurisdiction_ar: 'الكويت', potential: range('10.000', '20.000'), imposed: because('the demands') },
                { jurisdiction_id: 2, jurisdiction: 'Oman', jurisdiction_ar: 'عُمان', potential: because('the rules of it'), imposed: money('1.000') },
            ],
        }),
    }));

    for (const what of ['the demands', 'the rules of it']) assert.equal(text.split(`Nobody kept ${what}.`).length, 2, `${what}: ${text}`);
});

/*
 * The register of companies and one company's record, opened and read.
 *
 * What is held here are the places a page could say something untrue about a company: a planned one
 * counted with those that exist, a share somebody may not see, a yearly return nobody promised, a
 * warehouse called absent because it is out of reach, an empty record that reads as a full one.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import en from '../../i18n/en.js';
import { act, companies, fact, lack, masked, place, recordOf, refusal, registration, registrations, section, twin } from '../../testing/company.mjs';
import { LEGAL_MODULES } from '../../lib/legalModules.js';
import { inOrder, press, times, visit, written } from '../../testing/visit.mjs';
import { fromOutside, money, unavailable } from '../../testing/legal.mjs';

const READER = ['legal.view'];
const lines = (text) => text.split('\n');
/** The colour each word on a chip is given. */
const tones = (page) => Object.fromEntries(page.all('span')
    .map((piece) => [piece.text(), /chip--(\w+)/.exec([piece.props.class].flat().join(' '))?.[1]]).filter(([, tone]) => tone));

/* ── The register ────────────────────────────────────────────────────────────────────── */

const unfinished = { data: { unfinished: [], companies: [] }, meta: { ways: [] } };
const list = (...rows) => ({ '/legal/entities': companies(...rows), '/legal/onboarding': unfinished });

test('the register is one page of the one legal section, open to whoever may read it', async () => {
    assert.equal(LEGAL_MODULES.filter(({ to }) => to === '/legal/entities').length, 1);

    const text = await visit('/legal/entities', list({ name: 'Example Trading' }), { permissions: READER }, (page) => {
        assert.equal(page.where().name, 'legal.entities');
        assert.ok(!page.asked.some(({ path }) => path === '/legal/onboarding'), 'what is half entered is for those who enter it');
    });
    assert.match(text, /Example Trading/);
    assert.doesNotMatch(text, /Add a company/);
});

test('a company can be added, and one half entered is gone on with, where the list fails and where no company stands yet', async () => {
    const failed = () => new Response('{}', { status: 500 });
    const halfEntered = { data: { unfinished: [{ entity: { id: 4, name: 'Example Half Entered', name_ar: null }, parts: 6, gone_through: 1, next: null, started_by: null, last_at: '2026-12-20T09:00:00Z' }], companies: [] }, meta: { ways: [] } };

    await visit('/legal/entities', { ...list(), '/legal/entities': failed }, {}, (page) => {
        assert.equal(page.all('button').filter((one) => one.text().trim() === 'Add a company').length, 1);
    });
    await visit('/legal/entities', { ...list(), '/legal/entities': failed }, { permissions: READER }, (page) => assert.doesNotMatch(page.text(), /Add a company/));
    inOrder(await visit('/legal/entities', { ...list(), '/legal/onboarding': halfEntered }), 'Started and not finished', 'Example Half Entered', 'Add a company');
});

test('companies that exist and companies that are planned are counted apart', async () => {
    const answers = list({ name: 'Example One' }, { name: 'Example Two' }, { name: 'Example Planned', kind: 'planned', source: 'planned', company_links: [] });
    const text = await visit('/legal/entities', answers);

    inOrder(text, 'Not formed yet', 'Example Planned', 'Companies not formed yet owe nothing', '2 registered companies', 'Example One', 'Example Two');
    assert.equal(times(text, 'Example Planned'), 1, 'it stands in its own piece and not among those that exist');
    assert.doesNotMatch(text, /\b3\b/, 'no count adds the two together');
    assert.doesNotMatch(text, /Active/, 'the usual standing needs no word');

    const asleep = await visit('/legal/entities', list({ name: 'Example One', status: 'dormant' }, { name: 'Example Planned', kind: 'planned', source: 'planned', company_links: [], status: 'dormant' }));
    assert.equal(times(asleep, 'Dormant'), 1, 'a company that does not exist yet has no standing');
});

test('each source of figures has its own words, and a company with no ERP is not a fault', async () => {
    const sources = {
        odoo_linked: ['On Odoo', 'neutral'], multi_source: ['In several Odoo companies', 'info'], link_proposed: ['Odoo company to confirm', 'warning'],
        standalone: ['Not on Odoo', 'neutral'], planned: ['Not formed yet', 'neutral'],
    };

    for (const [source, [said, tone]] of Object.entries(sources)) {
        const company = { source, kind: source === 'planned' ? 'planned' : 'registered' };
        const inArabic = await visit('/legal/entities/1/who', recordOf({ company }), { locale: 'ar' });
        await visit('/legal/entities/1/who', recordOf({ company }), {}, (page) => assert.equal(tones(page)[said], tone, source));
        assert.doesNotMatch(inArabic, new RegExp(`${said}|legal\\.entities`), 'it has its own words in Arabic');
        if (source !== 'planned') assert.match(await visit('/legal/entities', list(company)), new RegExp(said));
    }
});

test('companies on more than one Odoo server are never read as one total', async () => {
    const read = (...connections) => {
        const answer = companies({ name: 'One' }, { name: 'Two' });
        answer.meta.scope.connection_ids = connections;

        return visit('/legal/entities', { ...list(), '/legal/entities': answer });
    };

    assert.match(await read(1, 2), /read from 2 Odoo systems\. No figure adds one to another\./);
    assert.doesNotMatch(await read(1), /Odoo systems/);
});

test('the search is asked of the server, and finding nothing is not the same as having nothing', async () => {
    const answers = { ...list({ name: 'Example Trading' }), '/legal/entities': ({ query }) => (query.get('search') ? { data: [], meta: { registered: 0, planned: 0, scope: { entity_ids: [], connection_ids: [] } } } : companies({ name: 'Example Trading' })) };

    await visit('/legal/entities', answers, {}, async (page) => {
        const box = page.all('input').find((piece) => piece.props.id === 'company-search');
        Object.assign(box, { value: 'nobody', _value: 'nobody' });
        await page.fire(box, 'input');
        await page.until(() => page.asked.some(({ query }) => query.get('search') === 'nobody'));
        assert.ok(page.asked.some(({ path, query }) => path === '/legal/entities' && query.get('search') === 'nobody'));
        assert.doesNotMatch(page.text(), /Nobody has recorded a company/);
    });
});

/* ── One company ─────────────────────────────────────────────────────────────────────── */

test('an old address still opens the company it named, and one out of reach says so', async () => {
    await visit('/legal/entities?entity=1', recordOf(), {}, (page) => {
        assert.deepEqual([page.where().name, page.where().params.entity], ['legal.entity', '1']);
    });

    const text = await visit('/legal/entities/9/who', { ...recordOf(), '/legal/entities/9/facts': { data: [] } }, {}, (page) => {
        const asked = page.asked.filter(({ path }) => path === '/legal/entities');
        assert.deepEqual(asked.map(({ query }) => query.getAll('entities[]')), [[], ['9']], 'it is asked for by name before it is not there');
    });
    assert.match(text, /This company is not among yours/);
});

test('a company of the entity that the reader was never given is counted and never named', async () => {
    const link = (id, over = {}) => ({ id, company_id: id, company_name: `Example Trading ${id}`, link_state: 'verified', ...over });
    const company = { company_links: [link(1), link(2, { company_name: null, connection_name: null })] };

    for (const [locale, said] of [['en', 'A company outside your access'], ['ar', 'شركة خارج صلاحيتك']]) {
        const text = await visit('/legal/entities/1/who', recordOf({ company }), { permissions: READER, locale });
        assert.equal(times(text, 'Example Trading 1'), 1);
        assert.equal(times(text, said), 1);
        assert.doesNotMatch(text, /null|undefined|Example Trading 2/);
    }
});

test('a company that was never given to the reader is neither confirmed nor taken off by them', async () => {
    const outside = { company_name: null, connection_name: null };
    const offered = async (links) => {
        let labels;
        await visit('/legal/entities/1/who', recordOf({ company: { company_links: links } }), {}, (page) => {
            labels = page.all('button').map((button) => button.text()).filter((label) => ['Confirm', 'Separate'].includes(label));
        });

        return labels;
    };
    const verified = { id: 1, company_id: 1, company_name: 'Example Trading 1', link_state: 'verified' };
    const proposed = { id: 9, company_id: 2, company_name: 'Example Trading 2', link_state: 'proposed', verified_at: null };

    assert.deepEqual(await offered([verified, { ...proposed, ...outside }]), ['Separate']);
    assert.deepEqual(await offered([{ ...verified, ...outside }, proposed]), ['Confirm', 'Separate']);
});

test('ownership is unknown, withheld, partial or whole, and only what is recorded is totalled', async () => {
    const owner = (name, percentage) => fact('shareholder', { name, percentage });
    const register = (state, total, unknown, holders) => ({
        data: { as_of: '2026-12-22', withheld: state === 'withheld', state, classes: holders.length === 0 ? [] : [{ class: null, state, total, unknown, holders }], chain: [], beneficial_owners: { state: 'unknown', owners: [] } },
    });
    const read = (answer, holders, options) => visit('/legal/entities/1/ownership', recordOf({ facts: holders, '/ownership': answer }), options);
    const two = [owner('Example One', 60), owner('Example Two', 25)];

    const nobody = await read(register('unknown', null, null, []), []);
    assert.match(nobody, /Nobody has recorded who owns/);
    assert.doesNotMatch(nobody, /\b0%/);

    const part = await read(register('incomplete', '85', '15', two), two);
    inOrder(part, '85% of the company is recorded. Who holds the other 15% is not known.', 'Example One', '60%');

    const whole = await read(register('complete', '100', '0', [owner('Example One', 100)]), [owner('Example One', 100)]);
    assert.doesNotMatch(whole, /not known/);

    const hidden = await read(register('withheld', null, null, two.map(masked)), two.map(masked), { permissions: READER });
    assert.match(hidden, /Who owns it is withheld/);
    assert.doesNotMatch(hidden, /\d%/, 'a total would give away what the rows withhold');
    assert.equal(times(hidden, 'Name withheld'), 2, 'how many there are is not what is withheld');
});

test('a protected record keeps its place and its dates and gives up nothing else', async () => {
    const director = masked(fact('director', { name: 'Example Director', role: 'Chair' }, { source_note: null, source_note_masked: true, evidence: { id: 3, title: null, title_ar: null, title_masked: true } }));
    const text = await visit('/legal/entities/1/people', recordOf({ facts: [director] }), { permissions: READER });

    inOrder(text, 'Directors', 'Name withheld', 'Since Jan 1, 2024', 'Role', '•••', 'Written down', 'Test clerk, Feb 3, 2026', 'Source', 'Note withheld', 'Document', 'Title withheld');
    assert.doesNotMatch(text, /Example Director|Chair/);
});

test('when something was true and when it was written down are two dates', async () => {
    const text = await visit('/legal/entities/1/activities', recordOf({
        facts: [fact('licence', { label: 'Example licence', expires_on: '2028-01-31' }, { expiry: { on: '2028-01-31', state: 'current' }, verified_at: '2026-03-04T08:00:00Z', verified_by: 'Test reviewer' })],
    }));

    inOrder(text, 'Example licence', 'Valid until Jan 31, 2028', 'Checked', 'Held true', 'Since Jan 1, 2024', 'Written down', 'Test clerk, Feb 3, 2026', 'Checked', 'Test reviewer, Mar 4, 2026');
});

test('an activity the platform knows is read in the reader’s language, and never by its key', async () => {
    const known = { code: { name: 'Import and export', name_ar: 'الاستيراد والتصدير', withheld: false } };
    const text = await visit('/legal/entities/1/activities', recordOf({ facts: [
        fact('actual_activity', { label: 'Import and export', code: 'import_export' }, { names: known }),
        fact('actual_activity', { label: 'Example importer of glassware', code: 'import_export' }, { names: known }),
    ] }), { locale: 'ar' });

    assert.equal(times(text, 'الاستيراد والتصدير') >= 2, true, 'one is called by it, and it stands beside the other');
    assert.match(text, /Example importer of glassware/, 'what somebody wrote in their own words stays as written');
    assert.doesNotMatch(text, /import_export|Import and export/);
});

test('a licence that ends soon, one that ended, and a record nobody checked are three different things', async () => {
    const licence = (label, on, state) => fact('licence', { label, expires_on: on }, { expiry: { on, state } });
    await visit('/legal/entities/1/activities', recordOf({
        facts: [licence('Ends soon', '2027-01-11', 'current'), licence('Has ended', '2026-12-01', 'expired'), licence('Holds', '2028-06-01', 'current')],
    }), {}, (page) => {
        const said = tones(page);
        assert.deepEqual([said['Ends in 20 days'], said.Expired, said['Not checked']], ['warning', 'danger', 'neutral']);
    });
});

test('how often a return is due is never guessed', async () => {
    const read = (row) => visit('/legal/entities/1/who', recordOf({ '/registrations': registrations([row]) }));

    const unknown = await read(registration());
    assert.match(unknown, /Nobody has said how often/);
    assert.doesNotMatch(unknown, /annual|yearly/i);
    assert.match(await read(registration({ filing_period_days: 90, filing_cycle: 'known' })), /Every 90 days/);

    const given = await read(registration({ filing_frequency: 'quarter', filing_frequency_name: { name: 'Every three months', name_ar: 'كل ثلاثة أشهر' }, filing_periods_from: '2026-02-01', filing_cycle: 'known' }));
    assert.match(given, /Every three months/);
    assert.match(given, /Feb 1, 2026/);
});

test('a registration nobody compared with its document is not drawn as settled', async () => {
    const answers = recordOf({ '/registrations': registrations([
        registration(), registration({ kind_name: { name: 'Withholding tax', name_ar: null }, verified_at: '2026-05-01T08:00:00Z', verified_by: 'Second clerk' }),
        registration({ kind_name: { name: 'Customs', name_ar: null }, status: 'suspended', status_name: { name: 'Suspended', name_ar: 'موقوف' } }),
    ]) });

    await visit('/legal/entities/1/who', answers, {}, (page) => {
        const said = tones(page);
        assert.deepEqual([said['Active, not checked'], said.Active, said.Suspended], ['neutral', 'positive', 'warning']);
    });
});

test('a registration for a tax is kept by whoever may keep those, and withheld from whoever may not see them', async () => {
    const licence = () => registration({ kind: 'trade_licence', kind_name: { name: 'Trade licence', name_ar: null }, is_tax: false });
    const why = { en: 'It needs the permission “View tax registrations and settings”.', ar: 'يحتاج إلى صلاحية «عرض التسجيلات والإعدادات الضريبية».' };
    const masked = Object.fromEntries(Object.keys(registration()).map((key) => [key, null]));
    const change = (page) => page.all('button').filter((button) => button.text() === 'Change').length;

    await visit('/legal/entities/1/who', recordOf({ '/registrations': registrations([registration(), licence()], { may: { keep: false, keep_taxes: true } }) }), { permissions: READER }, (page) => assert.equal(change(page), 1));
    await visit('/legal/entities/1/who', recordOf({ '/registrations': registrations([{ ...masked, id: 4, is_tax: true, kind_is_known: true, kind_name: { name: 'Tax registration', name_ar: 'تسجيل ضريبي' }, masked: true, withheld_because: why }], { may: { keep: true, keep_taxes: false }, taxes_withheld_because: why }) }), { permissions: READER }, (page) => {
        assert.match(page.text(), /Tax registration[\s\S]*Withheld[\s\S]*View tax registrations and settings/);
        assert.doesNotMatch(page.text(), /Nobody has said how often/, 'withheld is not the same as unknown');
        assert.equal(change(page), 0);
    });
});

test('a warehouse out of reach is not called absent, and none is not mentioned', async () => {
    const read = (over) => visit('/legal/entities/1/who', recordOf({ '/establishments': { data: [place(over)], meta: { warehouses: [] } } }));

    assert.match(await read({ warehouse_id: 4, warehouse_withheld: true }), /Linked to a warehouse you have no access to/);
    assert.match(await read({ warehouse_id: 4, warehouse: 'Example store' }), /Example store/);
    assert.doesNotMatch(await read({}), /Warehouse in Odoo/);
});

test('what nobody recorded about a company is named, and what is not legal residence is not presumed', async () => {
    const text = await visit('/legal/entities/1/who', recordOf({ company: { registration_number: 'EXAMPLE-1', functional_currency: 'KWD' } }));

    inOrder(text, 'Registration number', 'EXAMPLE-1', 'Not recorded: Legal form, Tax number, Formed on, Tax resident in.');
});

/* ── The overview ────────────────────────────────────────────────────────────────────── */

const overview = (answer, options, look) => visit('/legal/entities/1', recordOf({ '/twin': answer }), options, look);

test('what is missing is named and counted, and a part nobody filled in reads as not known', async () => {
    const answer = twin({
        record: { not_recorded: 2, to_check: 1 },
        sections: [
            section('tax', 'Tax standing', 'unknown', { not_recorded: 2, findings: [lack('Tax classification', 'nothing_recorded', 'Nobody has recorded this.'), lack('Tax residency', 'nothing_recorded', 'Nobody has recorded this.')] }),
            section('people', 'Who runs it', 'warning', { to_check: 1, findings: [lack('Directors', 'no_paper', 'Recorded with no document behind it.', { state: 'warning' })] }),
            section('identity', 'Who the company is', 'healthy', { on_record: 4 }),
            section('presence', 'Where it operates', 'unknown'),
        ],
    });

    const text = await overview(answer, {}, (page) => {
        const said = tones(page);
        assert.deepEqual([said['Not known'], said['To check'], said['In order']], ['warning', undefined, undefined], 'only what is not known and what is wrong has a mark of its own');
    });
    inOrder(text, 'Who runs it', 'To check', 'Who the company is', 'In order');
    inOrder(text, '2 things are missing', 'Tax classification, Tax residency', 'One more is on record and nobody has checked it.', 'Tax standing', '2 not recorded', 'Nobody has recorded this.');
    inOrder(text, 'Where it operates', 'Not known', 'Nothing is recorded here');
    assert.doesNotMatch(text, /\d+\s?% (complete|compliant)/, 'a share of a list is not a measure of anything');

    const many = Array.from({ length: 11 }, (_, at) => lack(`Thing ${at + 1}`, 'nothing_recorded', 'Nobody has recorded this.'));
    const long = await overview(twin({ record: { not_recorded: 11 }, sections: [section('tax', 'Tax standing', 'unknown', { not_recorded: 11, findings: many })] }));
    inOrder(long, '11 things are missing', 'Thing 8, 3 more');
});

test('what is withheld from a reader is not counted as missing', async () => {
    const owners = lack('Shareholders', 'not_yours_to_see', 'Your account does not show who owns the company.');
    const text = await overview(twin({
        record: { withheld: 1 }, sections: [section('ownership', 'Who owns it', 'unknown', { withheld: 1, findings: [owners] })],
    }));

    inOrder(text, 'Nothing is missing from what you may see', 'One more is on record and withheld from you.', 'Who owns it', '1 withheld from you', 'Your account does not show');
    assert.doesNotMatch(text, /not recorded|Nothing is missing(?! from)/);
    assert.doesNotMatch(text, /0 of 0/, 'out of nothing, a count says nothing');
});

test('a figure that cannot be given says why, and one from no books at all is not a zero', async () => {
    const figure = { key: 'turnover', window: 'fiscal_year', name: 'Turnover', name_ar: 'المبيعات', currency: 'KWD', metric: unavailable('missing_exchange_rate', 'Missing USD exchange rate on 2026-10-04.', 'سعر الدولار ناقص في 2026-10-04.'), from: '2026-01-01', to: '2026-12-22' };
    const read = await overview(twin({ position: { figures: [figure], companies_counted: 1 } }));
    inOrder(read, 'Turnover, this year', 'Not available', 'Missing USD exchange rate on 2026-10-04.');

    const none = await overview(twin());
    assert.match(none, /No confirmed Odoo company holds its books/);
    assert.doesNotMatch(none, /0\.000/);
});

test('a duty nobody could settle is said, and no duty on record is not a clean bill', async () => {
    const some = await overview(twin({ obligations: { on_record: 2, counts: { pending: 1, unknown: 1 }, next_due_on: '2027-01-30', unanswered: 1 } }));
    inOrder(some, 'Next one due', 'Jan 30, 2027', 'Still to do', '1', 'Not known', '1', 'One rule could not be answered');

    const none = await overview(twin());
    assert.match(none, /No duty is on record\. That does not mean there is none\./);
    assert.doesNotMatch(none, /\bMet\b|In order/);
});

test('the seven kinds of record stay seven, each named where there is none and each leading to where it is kept', async () => {
    const answer = twin({
        records: {
            branch: [{ id: 1, name: 'Example branch', name_ar: null }], establishment: [{ id: 2, name: 'Example store', name_ar: null, use: 'warehouse' }],
            warehouse: [{ id: 3, name: 'Store in Odoo', stands_for: null }, { id: 5, name: 'Second store in Odoo', stands_for: 2 }], tax_registration: [{ id: 4, kind: 'vat', where: { code: 'KW', name: 'Kuwait', name_ar: 'الكويت' } }],
        },
    });

    const text = await overview(answer, {}, (page) => {
        const leads = page.all('a').filter((link) => ['Example Trading', 'Example branch', 'Example store', 'Store in Odoo', 'Value added tax'].includes(link.text())).map(({ props }) => props.href);
        assert.deepEqual(leads, Array(5).fill('/legal/entities/1/who'));
    });
    inOrder(text, 'Legal entity', 'Example Trading', 'Company in Odoo', 'None recorded', 'Branches', 'Example branch', 'Other places of work', 'Example store', 'Warehouse',
        'Warehouses in Odoo', 'Store in Odoo', 'Linked to no place on record', 'Second store in Odoo', 'Linked to a place on record', 'Tax registrations', 'Value added tax', 'Kuwait', 'Plans and scenarios', 'None recorded');
});

test('a part of the page that is refused, that fails, or that is on its way is not an empty one', async () => {
    const answer = (status) => () => new Response(JSON.stringify({ message: 'No.' }), { status });

    const refused = await overview(answer(403));
    assert.match(refused, /You do not have access|not allowed|permission/i);

    await overview(answer(500), {}, (page) => {
        assert.match(page.text(), /Try again/);
        assert.doesNotMatch(page.text(), /None recorded/);
    });

    // The kinds of record could not be read, so nothing says that there are no directors.
    const blind = await visit('/legal/entities/1/people', { ...recordOf(), '/legal/fact-keys': answer(500) });
    assert.match(blind, /Try again/);
    assert.doesNotMatch(blind, /None recorded/);
});

/* ── Money ───────────────────────────────────────────────────────────────────────────── */

test('once its company in Odoo is confirmed, the record is read through that company', async () => {
    const answers = {
        ...recordOf({ company: { company_links: [{ id: 9, company_id: 2, company_name: 'Second Trading', link_state: 'proposed', verified_at: null }] } }),
        'POST /legal/entities/1/companies/9/verify': { data: {} },
    };

    await visit('/legal/entities/1/who', answers, {}, async (page) => {
        const shown = () => page.asked.findLast(({ path }) => path === '/legal/entities/1/facts').query.getAll('companies[]');
        assert.deepEqual(shown(), ['1']);

        await page.click('Confirm');
        await press(page, 'Confirm');
        assert.deepEqual(shown(), ['2'], 'the page would otherwise answer that this company is not among theirs');
    });
});

test('of books on Odoo only the months before them are asked about', async () => {
    const months = { data: [], meta: { year: 2026, years: [2026], currency: 'KWD', books: { read_from: 'odoo' }, rights: { prepare: true, record: true, approve: true }, quiet: [], before_books: ['2026-06', '2026-05'], accounts: [], accounts_in_all: 0, account_types: [] } };

    const text = await visit('/legal/entities/1/money', recordOf({ '/books/months': months }));
    inOrder(text, 'Before its books on Odoo', 'Nothing was booked', 'Nobody has said anything of these months.');
    assert.doesNotMatch(text, /Its entries, month by month/);

    const said = { id: 5, from: '2025-10-01', to: '2026-05-31', source_note: 'Said by its owner', document: null, said_by: 'Test clerk', said_at: '2026-12-22T09:00:00Z' };
    const after = await visit('/legal/entities/1/money', recordOf({ '/books/months': { ...months, meta: { ...months.meta, quiet: [said] } } }));
    assert.match(after, /Oct 1, 2025 – May 31, 2026/);
});

test('books kept outside Odoo keep their own currency and what could not be read is said by line', async () => {
    const row = (over) => ({
        id: 1, file_name: 'example-q1.csv', currency: 'KWD', covers_from: '2026-01-31', covers_to: '2026-03-31', state: 'accepted', state_name: { name: 'Approved', name_ar: 'معتمد' },
        may: { hand_in: false, put_away: false, withdraw: true }, rows: { read: 6, new: 6, repeated: 0, refused: 0 }, source_note: null, document: null, read_by: 'Test clerk', read_at: '2026-04-01T08:00:00Z',
        prepared_by: 'Test clerk', reviewed_by: 'Second clerk', reviewed_at: '2026-04-02T08:05:00Z', approved_by: 'The owner', approved_at: '2026-04-03T08:05:00Z', before_the_rule: false, sent_back: null, closed_by: null, closed_at: null, closing_reason: null, ...over,
    });
    const refused = row({ id: 2, file_name: 'example-q2.csv', state: 'read', state_name: { name: 'Read, not handed in', name_ar: 'قُرئ ولم يُقدَّم' }, rows: { read: 2, new: 1, repeated: 0, refused: 1 }, may: { hand_in: false, put_away: true, withdraw: false }, reviewed_by: null, reviewed_at: null, approved_by: null, approved_at: null });
    const answers = recordOf({
        company: { source: 'standalone', company_links: [] },
        '/books': { data: [refused, row()], meta: { rights: { prepare: true }, source: { fact_id: 1, label: 'Example accountant', kind: null, since: '2026-01-01' }, columns: [], account_types: [], note: { text: 'Kept apart from Odoo.', text_ar: 'منفصلة عن أودو.' } } },
        '/books/2': { data: { ...refused, problems: [{ line: 3, column: { key: 'date', name: 'Date', name_ar: 'التاريخ' }, text: 'Write the date as 2026-01-31.', text_ar: 'اكتب التاريخ هكذا: 2026-01-31.' }], totals: [{ currency: 'KWD', debit: '0', credit: '12500', balances: false }], lines: [] } },
    });

    const text = await visit('/legal/entities/1/money', answers);
    inOrder(text, 'Books kept outside Odoo', 'Kept apart from Odoo.', 'example-q2.csv', 'Read, not handed in', 'Could not be read', '1 entry', '3', 'Date', 'Write the date as 2026-01-31.');
    assert.doesNotMatch(text, /Hand in/, 'a file with a line nobody could read is not handed in');
    inOrder(text, 'example-q1.csv', 'Prepared by Test clerk', 'Reviewed by Second clerk, Apr 2, 2026', 'Approved by The owner, Apr 3, 2026');
    assert.match(text, /It can be handed in once every line can be read\. Correct the file and add it again\./);

    // Nothing relies on a file that was only read, so only taking back what counts needs a reason.
    for (const [act, id, sent] of [['Discard', 2, ['POST /legal/entities/1/books/2/close']], ['Take back', 1, []]]) {
        await visit('/legal/entities/1/money', { ...answers, [`POST /legal/entities/1/books/${id}/${id === 1 ? 'withdraw' : 'close'}`]: { data: {} } }, {}, async (page) => {
            await page.click(act);
            await press(page, act);
            assert.deepEqual(written(page).map(([address]) => address), sent, act);
        });
    }

    // A date beside Arabic letters is painted the other way round, which here would teach the wrong form.
    await visit('/legal/entities/1/money', answers, { locale: 'ar' }, (page) => assert.ok(page.all('td').some((cell) => cell.raw().includes('\u20662026-\u206001-\u206031\u2069')), 'the form a date is to be written in'));

    const reader = await visit('/legal/entities/1/money', answers, { permissions: READER }, (page) => {
        assert.ok(!page.asked.some(({ path }) => path.endsWith('/books')), 'the books of a company are financial figures');
    });
    assert.doesNotMatch(reader, /Books kept outside Odoo/);

    // An adviser reads its files. No engagement opens its months, and asking for them would go on the
    // log of what somebody from outside tried to reach.
    const adviser = await visit('/legal/entities/1/money?entity=1', { ...answers, '/auth/me': fromOutside(['corporate'], 'page:corporate_file', 'finance.view') }, {}, (page) => {
        assert.deepEqual(page.asked.map(({ path }) => path).filter((path) => path.includes('/books')), ['/legal/entities/1/books', '/legal/entities/1/books/2']);
    });
    assert.match(adviser, /Books kept outside Odoo/);
});

/* ── Writing ─────────────────────────────────────────────────────────────────────────── */

test('a record is written with the day it became true and where it came from, and a refusal lands under its box', async () => {
    let answer = refusal(['too_much:percentage', 'With this the shares pass 100%.']);
    const answers = recordOf({ 'POST /legal/entities/1/facts': () => answer });

    await visit('/legal/entities/1/ownership', answers, {}, async (page) => {
        await page.click('Add: Shareholders');
        await page.fill('Name', 'Example Partner');
        await page.fill('Percentage', '70');
        await page.fill('True since', '2026-05-01');
        await page.fill('Source', 'Share register, page 4');
        await press(page, 'Add');

        const alert = page.all('p').find((piece) => piece.props.role === 'alert' || /shares pass 100/.test(piece.text()));
        assert.ok(alert, page.text());
        assert.match(page.text(), /With this the shares pass 100%\./);
        assert.ok(page.all('input').some((box) => box.value === 'Example Partner'), 'what was typed is still there');

        answer = { data: fact('shareholder', { name: 'Example Partner', percentage: '40' }) };
        await page.fill('Percentage', '40');
        await press(page, 'Add');

        const [, second] = written(page);
        assert.deepEqual(second, ['POST /legal/entities/1/facts', {
            fact_key: 'shareholder', value: { name: 'Example Partner', percentage: '40' }, effective_from: '2026-05-01', source_note: 'Share register, page 4',
        }]);
        assert.ok(page.asked.filter(({ path }) => path === '/legal/entities/1/facts').length >= 4, 'the page asks for the record again');
    });
});

test('a change keeps the earlier record, and a mistake says that it never held and why', async () => {
    const held = fact('registered_address', { address: 'Example Street 1' });
    const answers = recordOf({ facts: [held], 'POST /legal/entities/1/facts': { data: held } });

    await visit('/legal/entities/1/who', answers, {}, async (page) => {
        const change = async () => {
            const within = page.all('details').find((piece) => piece.text().includes('Example Street 1'));
            await page.fire(within.all('button').find((button) => button.text() === 'Change'), 'click');
        };

        await change();
        await page.fill('Address', 'Example Street 2');
        await page.fill('Changed on', '2026-08-01');
        await press(page, 'Save');

        await change();
        await page.fill('What happened', 'wrong');
        await page.fill('Address', 'Example Street 11');
        await page.fill('What was wrong', 'A digit was left out');
        await press(page, 'Save');

        const bodies = written(page).map(([, body]) => body);
        assert.deepEqual(bodies[0], { fact_key: 'registered_address', value: { address: 'Example Street 2' }, effective_from: '2026-08-01', supersedes: held.id });
        assert.deepEqual(bodies[1], {
            fact_key: 'registered_address', value: { address: 'Example Street 11' }, effective_from: '2024-01-01', correction: true, reason: 'A digit was left out', supersedes: held.id,
        });
    });
});

test('a company entered in the wrong country is put right, and a place it cannot be in goes with it', async () => {
    const where = (id, code, name) => ({ id, code, level: code.includes('-') ? 'emirate' : 'country', country_code: code.slice(0, 2), name, name_ar: null, parent: null });
    const answers = {
        ...recordOf({ company: { country_code: 'KW', jurisdiction: where(1, 'KW', 'Kuwait'), formation_date: '2019-05-01' }, 'PATCH /legal/entities/1': { data: {} } }),
        '/legal/jurisdictions': { data: [where(1, 'KW', 'Kuwait'), where(2, 'AE', 'United Arab Emirates'), where(3, 'AE-DU', 'Dubai')] },
    };

    await visit('/legal/entities/1/who', answers, {}, async (page) => {
        const offered = () => {
            const caption = page.all('label').find((label) => label.text().startsWith('Emirate, free zone or registry'));
            const box = caption.all('select')[0] ?? page.all('select').find(({ props }) => props.id === caption.props.for);

            return box.options.map((option) => option.text()).filter((text) => text !== 'Choose');
        };
        const change = async () => {
            await page.click('Change');
            await page.fill('What happened', 'wrong');
            await page.fill('What was wrong', 'Another company of the group');
        };

        await change();
        assert.deepEqual(offered(), ['Kuwait']);
        await page.fill('Country', 'AE');
        assert.deepEqual(offered(), ['Dubai', 'United Arab Emirates']);
        await press(page, 'Save');

        await change();
        await page.fill('Country', 'AE');
        await page.fill('Emirate, free zone or registry', '3');
        await press(page, 'Save');

        assert.deepEqual(written(page).map(([, { country_code: country, jurisdiction_id: place }]) => [country, place]), [['AE', null], ['AE', 3]]);
    });
});

test('a registration that moves to another country leaves its authority behind', async () => {
    const where = (id, code, name) => ({ id, code, level: 'country', country_code: code, name, name_ar: null, parent: null });
    const authority = { id: 8, code: 'EXA', name: 'Example Tax Authority', name_ar: null };
    const held = registration({ authority_id: 8, authority });
    const answers = {
        ...recordOf({ '/registrations': registrations([held]), [`PATCH /legal/entities/1/registrations/${held.id}`]: { data: held } }),
        '/legal/jurisdictions': { data: [where(1, 'KW', 'Kuwait'), where(2, 'AE', 'United Arab Emirates')] },
        '/legal/jurisdictions/1': { data: { authorities: [authority] } },
        '/legal/jurisdictions/2': { data: { authorities: [] } },
    };

    await visit('/legal/entities/1/who', answers, {}, async (page) => {
        const change = async (place) => {
            const within = page.all('details').find((piece) => piece.text().includes('Value added tax'));
            await page.fire(within.all('button').find((button) => button.text() === 'Change'), 'click');
            await page.fill('Changed on', '2026-08-01');
            await page.fill('Place', place);
            await press(page, 'Save');
        };

        await change('1');
        await change('2');
        assert.deepEqual(written(page).map(([, { jurisdiction_id: place, authority_id: whose }]) => [place, whose]), [[1, 8], [2, null]]);
    });
});

test('a share passes on by a decision, and with the document that shows it', async () => {
    const holder = fact('shareholder', { name: 'Example Holder', percentage: '60' });
    const answers = recordOf({
        facts: [holder],
        '/governance-acts': { data: [act({ id: 9, kind: 'share_transfer', title: 'Transfer to a partner' })] },
        '/documents': { data: [{ id: 4, title: 'Signed transfer', title_ar: null, issued_on: '2026-04-30' }] },
        'POST /legal/entities/1/ownership/transfers': { data: {} },
    });

    await visit('/legal/entities/1/ownership', answers, {}, async (page) => {
        await page.click('Transfer a share');
        await page.fill('From', holder.id);
        await page.fill('Share handed over (%)', '12.5');
        await page.fill('Name', 'Example Partner');
        await page.fill('On', '2026-05-01');
        await page.fill('Decision behind it', '9');
        await press(page, 'Transfer');
        assert.match(page.text(), /Still needed: Document\./);

        // Words in the box are not a document, and are not taken for one.
        await page.fill('Document', 'signed');
        await press(page, 'Transfer');
        assert.match(page.text(), /Choose one from the list, or clear the box: Document\./);
        assert.deepEqual(written(page), []);

        await page.until(() => page.all('button').some((piece) => piece.text().startsWith('Signed transfer')));
        await page.fire(page.all('button').find((piece) => piece.text().startsWith('Signed transfer')), 'click');
        await press(page, 'Transfer');
        assert.deepEqual(written(page), [['POST /legal/entities/1/ownership/transfers', {
            from: holder.id, percentage: '12.5', to: { name: 'Example Partner' }, effective_on: '2026-05-01', caused_by_act_id: 9, evidence_document_id: 4,
        }]]);
    });
});

test('a day the record itself holds is not mistaken for the day it changed', async () => {
    const held = fact('market', { country: 'KW', since: '2019-05-01' });
    const answers = recordOf({ facts: [held], 'POST /legal/entities/1/facts': { data: held } });

    await visit('/legal/entities/1/activities', answers, {}, async (page) => {
        const change = async () => {
            const within = page.all('details').find((piece) => piece.text().includes('Kuwait'));
            await page.fire(within.all('button').find((button) => button.text() === 'Change'), 'click');
        };

        await change();
        await page.fill('Changed on', '2026-08-01');
        await press(page, 'Save');

        await change();
        await page.fill('What happened', 'wrong');
        await page.fill('What was wrong', 'It began earlier');
        await page.fill('True since', '2023-12-01');
        await press(page, 'Save');

        const [changed, mended] = written(page).map(([, body]) => body);
        assert.deepEqual([changed.value, changed.effective_from], [held.value, '2026-08-01']);
        assert.deepEqual([mended.value, mended.effective_from], [held.value, '2023-12-01']);
    });
});

test('somebody who only reads is offered nothing to write', async () => {
    const facts = [fact('registered_address', { address: 'Example Street 1' })];
    const answers = recordOf({ facts, '/establishments': { data: [place()], meta: { warehouses: [] } }, '/registrations': registrations([registration()], { may: { keep: false, keep_taxes: false } }) });
    const text = await visit('/legal/entities/1/who', answers, { permissions: READER });

    for (const act of ['Add', 'Change', 'End this', 'Set aside', 'Mark as checked', 'Close this place', 'Separate', 'Fill in what is missing']) {
        assert.ok(!lines(text).includes(act), `${act} is offered to a reader`);
    }
});

test('capital that is withheld or did not come is not called capital nobody recorded', async () => {
    const capital = async (answer) => {
        let said = null;
        await visit('/legal/entities/1/ownership', recordOf({ '/capital': answer }), {}, (page) => { said = page.text(); });
        const from = said.indexOf(en.legal.folder.capital);

        return said.slice(from, said.indexOf(en.legal.owners.dividends, from));
    };
    const of = (over) => ({ data: { as_of: '2026-12-22', withheld: false, state: 'unknown', classes: [], history: [], ...over } });

    assert.ok((await capital(of())).includes(en.legal.record.none));
    for (const answer of [of({ withheld: true }), () => new Response('{}', { status: 500 })]) assert.ok(!(await capital(answer)).includes(en.legal.record.none));
    assert.ok((await capital(of({ withheld: true }))).includes(en.legal.shared.withheld));
});

test('no figure drifts out of an Arabic sentence', async () => {
    const answers = recordOf({
        company: { registration_number: 'EXAMPLE-1001', name_ar: 'شركة (مثال)' },
        facts: [fact('shareholder', { name: 'Example One', percentage: '60.5' }), fact('share_capital', { amount: '100000', currency: 'KWD' })],
        '/ownership': { data: { as_of: '2026-12-22', withheld: false, state: 'incomplete', classes: [{ class: null, state: 'incomplete', total: '60.5', unknown: '39.5', holders: [] }], chain: [], beneficial_owners: { state: 'unknown', owners: [] } } },
        '/twin': twin({ position: { figures: [{ key: 'turnover', window: 'fiscal_year', name: 'Turnover', name_ar: 'المبيعات', currency: 'KWD', metric: money('-1250.500'), from: '2026-01-01', to: '2026-12-22' }], companies_counted: 1 } }),
    });

    for (const path of ['/legal/entities/1', '/legal/entities/1/ownership', '/legal/entities/1/who']) {
        await visit(path, answers, { locale: 'ar' }, (page) => assert.deepEqual(page.driftingFigures(), [], path));
    }
});

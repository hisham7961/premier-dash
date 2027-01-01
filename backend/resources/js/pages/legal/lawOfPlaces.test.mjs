/*
 * The rules on record, the places they are of, and one place with its law subject by subject.
 * Every place, version and rule is invented.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { legalEntities } from '../../testing/legal.mjs';
import { worded } from '../../testing/legalDuty.mjs';

const READS = ['legal.view'];
const KEEPS = ['legal.view', 'legal.manage_jurisdictions'];
const country = worded('country', 'Country', 'دولة');
const zone = worded('free_zone', 'Free zone', 'منطقة حرة');
const support = (code, en) => ({ ...worded(code, en, en), means: worded(code, `${en} means this.`, `${en} means this.`) });
const held = (over = {}) => ({ in_force: 0, in_preparation: 0, invented: 0, of: 14, ...over });
const place = (id, name, over = {}) => ({
    id, parent_id: null, code: `P${id}`, name, name_ar: name, level_name: country, is_switched_off: false, held: held(), certified: null,
    support: support('nothing_held', 'Nothing held'), ...over,
});
const tree = (rows, over = {}) => ({ data: rows, meta: { with_law_in_force: rows.filter((one) => one.held.in_force > 0).length, first_places_missing: 0, levels: [], ...over } });

async function visit(at, answers, { permissions = READS, locale = 'en' } = {}, look = () => {}) {
    const page = await openPage(at, { permissions, locale, answers: { '/legal/entities': legalEntities(), ...answers } });
    try {
        await look(page);

        return page.text();
    } finally {
        page.close();
    }
}

/* ── The places ────────────────────────────────────────────────────────────────────────── */

const PLACES = [
    place(1, 'Example Land', { held: held({ in_force: 3, in_preparation: 1 }), support: support('rules_approved', 'Rules approved') }),
    place(2, 'Example Harbour', { parent_id: 1, level_name: zone, held: held({ in_force: 1 }), support: support('rules_approved', 'Rules approved') }),
    place(3, 'Example Hills', { parent_id: 1, level_name: zone }),
    place(4, 'Far Example'),
];

test('a country with law stands with what is held for it and the places in it, and those nobody wrote about are named apart', async () => {
    const text = await visit('/legal/jurisdictions', { '/legal/jurisdictions/coverage': tree(PLACES) }, {}, (page) => {
        for (const id of [1, 2, 3, 4]) assert.ok(page.all('a').some((link) => link.props.href === `/legal/jurisdictions/${id}`), `place ${id} opens`);
        assert.ok(!page.text().includes('Add a place'), 'a reader adds nothing');
    });

    assert.match(text, /Places with rules in force\s*2/);
    assert.match(text, /Example Land Country[\s\S]*3 subjects in force, 1 being prepared[\s\S]*Example Harbour Free zone[\s\S]*1 subject in force[\s\S]*Nothing on record\s*Example Hills/);
    assert.match(text, /Nothing on record\s*Far Example/);
});

test('a place that is switched off says so, whether or not there is law for it', async () => {
    const text = await visit('/legal/jurisdictions', { '/legal/jurisdictions/coverage': tree(PLACES.map((one) => ({ ...one, is_switched_off: one.id === 1 || one.id === 4 }))) });

    assert.equal(text.match(/Switched off/g).length, 2);
});

test('with no place on record whoever keeps them is offered the first ones', async () => {
    const answers = { '/legal/jurisdictions/coverage': tree([], { first_places_missing: 12 }) };

    assert.match(await visit('/legal/jurisdictions', answers, { permissions: KEEPS }), /No country is on record yet[\s\S]*Add 12 suggested places[\s\S]*Add a place/);
    assert.doesNotMatch(await visit('/legal/jurisdictions', answers), /suggested places|Add a place/);
});

/* ── One place ─────────────────────────────────────────────────────────────────────────── */

const subject = (topic, name, over = {}) => ({
    topic, name: worded(topic, name, name), standing: worded('in_force', 'In force', 'ساري'), pack_id: 10, test_only: false, version_label: '2026.01', effective_from: '2026-01-01',
    effective_to: null, waiting: null, rules: [{ status: 'active', count: 1, ...worded('active', 'In force', 'سارية') }], unread_shares: [], proposed_by_a_model: 0,
    sources: [{ id: 41, name: 'Example act', name_ar: null }], last_verified_on: '2026-12-01', not_verified: 0, rules_without_a_source: 0, ...over,
});
const governs = (id, pack, title, value) => ({
    rule: { id, title, title_ar: title, country_pack_id: pack }, version_id: id, effective_from: '2026-01-01', effective_to: null, kind_name: worded('rate', 'A rate', 'نسبة'),
    gives: [{ field: 'rate', label: worded('rate', 'Rate', 'النسبة'), value: worded('value', value, value) }],
});
const TOPICS = [
    subject('vat', 'Tax on sales'),
    subject('payroll', 'Payroll', { pack_id: 11, waiting: { version_id: 77, version_label: '2027.01', standing: worded('draft', 'Draft', 'مسودة') } }),
    subject('customs', 'Customs', { standing: worded('nothing', 'Nothing on record', 'لا شيء'), pack_id: null, rules: [], sources: [] }),
];
const whole = (inForce, answers = {}) => ({
    '/legal/jurisdictions/1': {
        data: { ...place(1, 'Example Land'), currency_code: null, timezone: null, notes: null, is_active: true, switched_off: null, children: [], lineage: [{ id: 1, name: 'Example Land', name_ar: 'Example Land' }], authorities: [], fiscal_year_start_month: null, fiscal_year_start_day: null },
        meta: { dependents: { records_total: 1, knowledge_total: 0 }, authority_kinds: [] },
    },
    '/legal/jurisdictions/1/coverage': { data: { topics: TOPICS, summary: { in_force: 2, of: 3, in_preparation: 0, invented: 0 }, published: null, support: support('rules_approved', 'Rules approved') } },
    '/legal/rules/in-force': { data: inForce },
    '/legal/jurisdictions/1/forms-of-company': { data: { forms: [], unsettled: [] } },
    '/legal/jurisdictions/1/rule-research': { data: [], meta: { may_ask: false, no_model: null, texts: [], subjects: [] } },
    '/legal/jurisdictions/1/source-searches': { data: [], meta: { may_ask: false, missing: [], needs: null, total: 0, page: 1, per_page: 10, pages: 1 } },
    '/legal/jurisdictions/1/discoveries': { data: [], meta: { may_ask: false, subjects: [], sites: [], total: 0, current_page: 1, per_page: 10, last_page: 1 } },
    '/legal/jurisdictions/1/exchange-rates': { data: [], meta: { jurisdiction: { id: 1 }, total: 0, page: 1, per_page: 20, pages: 1 } },
    ...answers,
});

test('the rules of a place are read subject by subject, what waits for somebody first', async () => {
    const answers = whole({ governing: [governs(5, 10, 'Tax on sales (example)', '5%'), governs(6, 11, 'Share of wages (example)', '11%'), governs(7, 99, 'A rule of no subject (example)', '3%')], ambiguous: [] });

    await visit('/legal/jurisdictions/1', answers, {}, async (page) => {
        assert.match(page.text(), /Nothing on record about[\s\S]*Customs[\s\S]*Being prepared: 2027\.01 \(Draft\)[\s\S]*Tax on sales[\s\S]*Other rules in force here/);
        assert.match(page.text(), /Share of wages \(example\)\s*A rate\s*Rate 11%/);
        assert.ok(!page.text().includes('Tax on sales (example)'), 'the rules of another subject open with it');
        await page.click(page.all('button').find((one) => one.text().startsWith('Tax on sales')).text());
        assert.match(page.text(), /Tax on sales \(example\)\s*A rate\s*Rate 5%[\s\S]*Texts behind them\s*Example act/);
        await page.click(page.all('button').find((one) => one.text().startsWith('Other rules')).text());
        assert.match(page.text(), /A rule of no subject \(example\)/);
    });
});

test('two versions that claim the same day are both shown above the subjects', async () => {
    const answers = whole({ governing: [], ambiguous: [{ versions: [governs(8, 10, 'One reading (example)', '5%'), governs(9, 10, 'Another reading (example)', '7%')] }] });

    assert.match(await visit('/legal/jurisdictions/1', answers), /Two versions claim this day[\s\S]*One reading \(example\)[\s\S]*Another reading \(example\)[\s\S]*No rule is in force here today\./);
});

test('a place with no law of its own says so, and names the places whose law reaches into it with the way to them', async () => {
    const answers = whole({ governing: [], ambiguous: [] });
    const [record, held] = [answers['/legal/jurisdictions/1'], answers['/legal/jurisdictions/1/coverage']];
    const bare = { ...answers,
        '/legal/jurisdictions/1': { ...record, data: { ...record.data, lineage: [{ id: 1, name: 'Example Zone', name_ar: 'Example Zone' }, { id: 3, name: 'Example Emirate', name_ar: 'Example Emirate' }, { id: 2, name: 'Example Land', name_ar: 'Example Land' }] } },
        '/legal/jurisdictions/1/coverage': { data: { ...held.data, topics: [TOPICS[2]], summary: { in_force: 0, of: 1, in_preparation: 0, invented: 0 }, support: support('nothing_held', 'Nothing held') } } };

    await visit('/legal/jurisdictions/1', bare, {}, async (page) => {
        assert.match(page.text(), /Nobody has begun on the law of this place\. No rule is in force here today\.\s*The law of the place around it reaches here too:\s*Example Emirate,\s*Example Land/);
    });
});

/* ── The rules on record ───────────────────────────────────────────────────────────────── */

const pack = (id, topic, name, where, over = {}) => ({
    id, topic, topic_name: worded(topic, name, name), title: `${name} (example)`, title_ar: `${name} (example)`, test_only: false, jurisdiction: { id: where, name: `Example ${where}`, name_ar: `Example ${where}` },
    version: { id: id * 10, version_label: '2026.01', effective_from: '2026-01-01', effective_to: null }, standing: worded('in_force', 'In force', 'ساري'), ...over,
});
const hand = (id, over = {}) => ({
    pack: { id, topic: 'vat', topic_name: worded('vat', 'Tax on sales', 'Tax on sales'), title: 'Tax on sales (example)', title_ar: 'Tax on sales (example)', test_only: false }, place: { id: 1, name: 'Example 1', name_ar: 'Example 1' },
    version: { id: 900 + id, version_label: '2027.01', effective_from: '2027-01-01', effective_to: null, worded: worded('draft', 'Draft', 'مسودة') }, rules: 4, rules_done: 1, proposed_by_a_model: 0, waiting: [], next: null, ...over,
});

test('what is in force is a sheet of subjects and places, and what is being prepared says what it waits for', async () => {
    const answers = {
        '/legal/packs': { data: [pack(1, 'vat', 'Tax on sales', 1), pack(2, 'payroll', 'Payroll', 1), pack(3, 'vat', 'Tax on sales', 2)], meta: {} },
        '/legal/packs/in-hand': { data: [hand(1)], meta: { total: 1 } },
    };
    const text = await visit('/legal/rules', answers, {}, (page) => {
        assert.ok(page.all('a').some((link) => link.props.href === '/legal/rules/packs/3'), 'each version in force opens');
        assert.ok(page.all('a').some((link) => link.props.href === '/legal/rules/packs/1?version=901'), 'and the one in hand');
        assert.ok(!page.text().includes('Bring in a file'));
    });

    assert.match(text, /Law on record\s*3[\s\S]*Versions being prepared 1\s*Tax on sales \(example\)\s*Example 1, 2027\.01, From Jan 1, 2027, Draft\s*1 of 4 rules ready/);
});

test('where what is on record does not answer, a pack is still brought in and what is being prepared still stands', async () => {
    const answers = { '/legal/packs': () => new Response('{}', { status: 500 }), '/legal/packs/in-hand': { data: [hand(1)], meta: { total: 1 } } };
    const text = await visit('/legal/rules', answers, { permissions: KEEPS }, async (page) => {
        await page.click('Bring in a file');
        assert.match(page.text(), /\.json|Choose a file/i, 'the form opens');
    });

    assert.match(text, /Try again[\s\S]*Versions being prepared 1\s*Tax on sales \(example\)\s*Example 1, 2027\.01/);
});

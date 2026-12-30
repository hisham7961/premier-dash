/*
 * What a business does and what that asks of it, opened and read: that a licence is not a practice,
 * that every requirement names the activity and the rules behind it, and that what nobody has
 * researched never reads as something that does not apply.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { legalChoices, legalEntities, productPriorities } from '../../testing/legal.mjs';
import { inOrder, press, times, visit, written } from '../../testing/visit.mjs';

const KUWAIT = { code: 'KW', name: 'Kuwait', name_ar: 'الكويت' };
const LISTED = [
    { code: 'trading', label: 'Trading', label_ar: 'التجارة' },
    { code: 'cosmetics', label: 'Cosmetics', label_ar: 'مستحضرات التجميل' },
    { code: 'import_export', label: 'Import and export', label_ar: 'الاستيراد والتصدير' },
];

const fact = (id, kind, over = {}) => ({
    id, kind, value: { code: 'cosmetics', label: 'Cosmetics' }, provenance: 'verified', is_confirmed: true,
    effective_from: '2026-01-01', effective_to: null, recorded_at: null, verified_at: null, source_note: 'Licence SYN-1', ...over,
});
const none = { yes: 0, unknown: 0, exempt: 0, no: 0 };
const covered = (reason, approved = 0) => ({ jurisdiction_id: 1, coverage: reason === 'rules_approved' ? 'rules_approved' : 'none', reason, recorded: approved, sourced: approved, approved });

const activity = (code, over = {}) => ({
    code, ...LISTED.find((one) => one.code === code), is_listed: true, standing: 'licensed_and_carried_on',
    licensed: [fact(1, 'licensed_activity')], actual: [fact(2, 'actual_activity')], topics: [], requirement_ids: [], counts: none,
    coverage: [covered('no_rules_researched')], ...over,
});

const rule = (id, title, over = {}) => ({
    rule_id: id, rule_version_id: id, version_label: `2026.${id}`, effective_from: '2026-01-01', effective_to: null, title, title_ar: `${title} بالعربية`,
    kind: 'filing_requirement', applicability: 'yes', asks_for: [], leaves_out: [], activities: [], in_force: true, ...over,
});

const requirement = (id, over = {}) => ({
    obligation_id: id, jurisdiction_id: 1, jurisdiction: KUWAIT, reached_through: [], topic: 'sector_specific', title: `Requirement ${id}`, title_ar: `المتطلب ${id}`,
    kind: 'filing_requirement', group: 'brought_by_activity', activities: ['cosmetics'], applicability: 'yes', compliance_status: 'pending', lifecycle_state: 'draft',
    period_start: '2026-10-01', period_end: '2026-12-31', due_on: null, rules: [rule(id, `Rule ${id}`, { asks_for: ['cosmetics'], activities: ['cosmetics'] })], exemptions: [], ...over,
});

const scope = (over = {}) => ({
    data: {
        legal_entity: { id: 1, name: 'First Trading Company W.L.L.', name_ar: 'شركة الأولى' },
        activities: [activity('cosmetics', { requirement_ids: [10], counts: { ...none, yes: 1 }, coverage: [covered('rules_approved', 1)] })],
        markets: [], requirements: [requirement(10)], counts: { yes: 1, unknown: 0, exempt: 0, no: 0 },
        jurisdictions: [{ id: 1, level: 'country', ...KUWAIT, reached_through: [], rules_for_everybody: 3, topics_in_force: [] }],
        dashboard: { is_set: false, only_on_the_dashboard: [] }, ...over,
    },
    meta: { as_of: '2026-12-22', activities: LISTED, kinds: [], note: 'A country with none has not been researched.', note_ar: 'البلد الذي لا قواعد له لم يُبحث بعد.' },
});

const read = (answer, options, look, more = {}) => visit('/legal/industries', { '/legal/entities/1/activities': answer, '/legal/product-priorities': productPriorities(), ...more }, options, look);

/* ── One business ─────────────────────────────────────────────────────────────────────── */

test('a requirement names the activity that brings it and every rule that asks for it, and is counted once', async () => {
    const text = await read(scope({
        requirements: [requirement(10, {
            activities: ['cosmetics', 'import_export'],
            rules: [rule(1, 'Quarterly return', { asks_for: ['import_export'] }), rule(2, 'Supplements annex', { asks_for: ['cosmetics'], leaves_out: ['trading'] })],
        })],
    }));

    assert.match(text, /Requirements its activities bring\n1/);
    // It stands under the name of its country and under the reason, so its line names the activities alone.
    assert.match(text, /Kuwait[\s\S]*Because of what it does[\s\S]*Requirement 10\n?[\s\S]*Cosmetics,? (and )?Import and export/);
    inOrder(text, 'Quarterly return', 'Version 2026.1, in force since Jan 1, 2026', 'Asks about Import and export.', 'Supplements annex', 'Asks about Cosmetics. Leaves out Trading.');
    // The title of the requirement, and its name among what the activity brings.
    assert.equal(times(text, 'Requirement 10'), 2);
});

test('a licence and a practice are two records, and the one that is missing is said', async () => {
    const text = await read(scope({ activities: [
        activity('cosmetics', { standing: 'no_licence_on_record', licensed: [] }),
        activity('trading', { standing: 'licensed_only', actual: [] }),
        activity('import_export', { standing: 'not_confirmed', licensed: [], actual: [fact(5, 'actual_activity', { provenance: 'asserted', is_confirmed: false })] }),
    ], requirements: [] }));

    assert.match(text, /Cosmetics[\s\S]*?No licence on record[\s\S]*?No licence that names it is recorded\./);
    assert.match(text, /Trading[\s\S]*?Licensed, not carried on[\s\S]*?Nobody has recorded that it is carried on\./);
    assert.match(text, /Import and export[\s\S]*?Not confirmed[\s\S]*?Stated, not confirmed/);
    // Two were checked, and the third is waited for and read by no rule.
    assert.match(text, /Read from 2 confirmed activities and 1 country\./);
    assert.match(text, /Activities to confirm\n1/);
});

test('what no rule was approved for is not researched, and is never called inapplicable', async () => {
    const text = await read(scope({ activities: [activity('cosmetics')], requirements: [], markets: [
        fact(9, 'supplier_country', { value: { country: 'VN' }, jurisdiction_id: null }),
    ] }));

    assert.match(text, /Not researched/);
    assert.match(text, /No approved rule brings a requirement because of what this business is recorded as doing\./);
    assert.match(text, /Vietnam: Has suppliers there[\s\S]*Nobody has researched the rules of this country here yet, so it brings no requirement\./);
    assert.doesNotMatch(text, /Does not apply|compliant|allowed/i);
});

test('an exemption stands beside the requirement it lets off, and says when it ended', async () => {
    const letOff = { title: 'Small importers', title_ar: 'صغار المستوردين', kind: 'exemption', rule_version_id: 30, version_label: '1', scope: 'importers', is_full: true, activity: 'import_export', effective_from: '2026-01-01', effective_to: null, ended_on: null, ended_because: null };
    const text = await read(scope({ requirements: [
        requirement(11, { group: 'regardless', activities: [], applicability: 'exempt', exemptions: [letOff] }),
        requirement(12, { group: 'regardless', activities: [], exemptions: [{ ...letOff, ended_on: '2026-06-30' }] }),
    ] }));

    assert.match(text, /1\s*Exempt from/);
    inOrder(text, 'Requirement 11', 'Small importers', 'Exempt for importers', 'since Jan 1, 2026', 'Requirement 12', 'ended on Jun 30, 2026');
});

test('an activity known only by the words of a licence is matched to the list, and its words go with it', async () => {
    const worded = activity('trading', { code: null, label: 'General contracting', label_ar: 'General contracting', is_listed: false, standing: 'not_confirmed', actual: [], coverage: [] });
    await read(scope({ activities: [worded] }), {}, async (page) => {
        await page.click('Record it by its name on the list');
        await page.fill('Activity', 'trading');
        await page.fill('Since', '2026-02-01');
        await page.click('Save');

        assert.deepEqual(written(page), [
            ['POST /legal/entities/1/activities', { kind: 'licensed_activity', code: 'trading', label: 'General contracting', effective_from: '2026-02-01' }],
        ]);
    }, { 'POST /legal/entities/1/activities': { data: fact(20, 'licensed_activity') } });
});

test('a record is confirmed with what it was checked against, and ended with its last day', async () => {
    const open = activity('cosmetics', { standing: 'not_confirmed', licensed: [], actual: [fact(5, 'actual_activity', { provenance: 'asserted', is_confirmed: false })] });
    await read(scope({ activities: [open] }), {}, async (page) => {
        await page.click('Confirm');
        await page.fill('Checked against', 'Inspection SYN-3');
        await press(page, 'Confirm');

        await page.click('End');
        await page.fill('Last day', '2026-11-30');
        await press(page, 'End');

        assert.deepEqual(written(page), [
            ['POST /legal/entities/1/activities/5/confirmation', { checked_against: 'Inspection SYN-3' }],
            ['POST /legal/entities/1/activities/5/end', { last_day: '2026-11-30' }],
        ]);
    }, { 'POST /legal/entities/1/activities/5/confirmation': { data: fact(5, 'actual_activity') }, 'POST /legal/entities/1/activities/5/end': { data: fact(5, 'actual_activity') } });
});

test('what only the dashboard shows decides nothing, and a reader is offered nothing to press', async () => {
    const text = await read(scope({ dashboard: { is_set: true, only_on_the_dashboard: [{ ...LISTED[0], is_listed: true }] } }), { permissions: ['legal.view'] });

    assert.match(text, /The dashboard is set to show Trading for this business[\s\S]*decides nothing about requirements\./);
    assert.doesNotMatch(text, /Record an activity|Record a country|\nConfirm\n|\nEnd\n/);
});

/* ── Country by country ───────────────────────────────────────────────────────────────── */

const coverage = {
    data: [
        { id: 1, level: 'country', ...KUWAIT, rules_for_everybody: 3, topics_in_force: [], activities: { trading: covered('no_rules_researched'), cosmetics: { ...covered('rules_approved', 2), recorded: 3 }, import_export: { ...covered('rules_recorded_and_not_in_force'), recorded: 1 } } },
        { id: 2, level: 'country', code: 'OM', name: 'Oman', name_ar: 'عُمان', rules_for_everybody: 0, topics_in_force: [], activities: { trading: covered('no_rules_researched'), cosmetics: covered('no_rules_researched'), import_export: covered('no_rules_researched') } },
    ],
    meta: { as_of: '2026-12-22', activities: LISTED, total: 2, per_page: 50, current_page: 1, last_page: 1, note: 'Approved means one rule at least.', note_ar: 'معتمدة تعني قاعدة واحدة على الأقل.' },
};

test('a country with nothing researched is listed like the others and says so', async () => {
    const text = await visit('/legal/industries/coverage', { '/legal/activity-coverage': coverage });

    assert.match(text, /Countries with approved rules about an activity\n1\nOut of 2 countries on record\./);
    inOrder(text, 'Cosmetics', '3 recorded, 2 with a source, 2 approved', 'Rules approved');
    inOrder(text, 'Import and export', '1 recorded, 0 with a source, 0 approved', 'Recorded, none in force', 'Oman', '0 rules for every business', 'No activity researched');
});

test('one activity is read across every country', async () => {
    await visit('/legal/industries/coverage', { '/legal/activity-coverage': coverage, '/legal/choices/view': legalChoices() }, {}, async (page) => {
        await page.click('Every country');
        await page.fill('Activity', 'import_export');
        await page.click('Apply');

        assert.match(page.text(), /Countries with approved rules about Import and export\n0/);
        inOrder(page.text(), 'Kuwait', 'Recorded, none in force', 'Oman', 'Not researched');
        // Every activity comes with every country, so choosing one of them asks for nothing new.
        assert.equal(page.asked.filter(({ path }) => path === '/legal/activity-coverage').length, 1);
    });
});

test('the products to see to first are those of the chosen business, whatever activity is looked at', async () => {
    await read(scope(), {}, async (page) => {
        await page.narrow({ jurisdiction: 1, activity: 'cosmetics' });

        const { query } = page.asked.filter(({ path }) => path === '/legal/product-priorities').at(-1);
        assert.deepEqual(['legal_entity_id', 'jurisdiction_id', 'activity_code'].map((name) => query.get(name)), ['1', '1', null]);
        assert.match(page.text(), /What to see to first/);
    });

    // Where products are turned off for it, this page says nothing of them.
    const off = () => new Response(JSON.stringify({ error: 'not_turned_on', message: 'Products are turned off.' }), { status: 403 });
    assert.doesNotMatch(await read(scope(), {}, () => {}, { '/legal/product-priorities': off }), /What to see to first|turned off/);
});

test('both pages read in Arabic, with their figures where they were written', async () => {
    const drifting = [];
    const watch = (page) => { drifting.push(...page.driftingFigures()); };

    const business = await read(scope(), { locale: 'ar' }, watch);
    const places = await visit('/legal/industries/coverage', { '/legal/activity-coverage': coverage }, { locale: 'ar' }, watch);

    assert.match(business, /مستحضرات التجميل/);
    assert.match(business, /المتطلب 10/);
    assert.match(places, /عُمان/);
    assert.doesNotMatch(`${business}${places}`, /legal\.(industries|shared)\.|[٠-٩]/);
    assert.deepEqual(drifting, []);
});

test('a business the reader may not see is not shown as one that does nothing', async () => {
    const text = await visit('/legal/industries', { '/legal/entities': legalEntities(), '/legal/product-priorities': productPriorities(), '/legal/entities/1/activities': () => new Response(JSON.stringify({ message: 'x' }), { status: 404 }) });

    assert.doesNotMatch(text, /No activity is recorded/);
});

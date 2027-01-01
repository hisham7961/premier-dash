/*
 * Contracts that are being written: one draft, read on its page and named in the list of drafts.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { inOrder, visit } from '../../testing/visit.mjs';
import { fromTheOfficer } from '../../testing/legal.mjs';

const name = (en, ar) => ({ name: en, name_ar: ar });
const version = (number, writer, at, over = {}) => ({
    version: number, how: writer ? 'written' : 'composed', how_label: writer ? name('Written by a person', 'كتبه شخص') : name('Put together from the template and what is on record', 'جُمعت من القالب ومما هو مسجّل'),
    written_by: writer, by_the_officer: writer === null, written_at: at, open_places: 0, by_model: 0, approved: false, erased_at: null, ...over,
});

/** A draft as the list of drafts gives it: who wrote its newest version, and when. */
const row = ([newest], over = {}) => ({
    id: 6, legal_entity_id: 1, kind: 'draft', title: 'Example services contract', title_ar: 'عقد خدمات مثال', masked: false,
    contract_type: 'service', contract_type_label: name('Service', 'خدمة'), language: 'en', language_label: name('English', 'الإنجليزية'),
    state: 'in_work', state_label: name('In work', 'قيد الكتابة'), version: newest.version, version_in_use: null, open_places: 0, by_model: 0,
    written_by: newest.written_by, by_the_officer: newest.by_the_officer, written_at: newest.written_at, template: null, contract: null, ...over,
});

/** The same with its words and what can be done about it. This reader may only read. */
const whole = (versions, over = {}) => ({
    ...row(versions), from_the_officer: null, withheld_because: null, erased_at: null,
    clauses: [{
        key: 'c1', heading: 'What is supplied', heading_ar: null, text: 'Example cleaning of one office.', text_ar: null,
        by: 'template', by_label: name('From the template', 'من القالب'), model: null, taken_over_by: null, taken_over_at: null, rests_on: null,
    }],
    open: { places: [], unwritten: [] }, filled: [], on_record: [], in_the_way: [], approval: null, versions, paper: null, may_make_its_paper: false, signed_paper: null,
    ended_at: null, ended_by: null, ended_because: null, made_by: 'Example writer', may_write: false, rules: [], model: null, ...over,
});

const PAGE = '/legal/entities/1/contract-texts';
const read = (one, options) => visit('/legal/documents/contracts/6?entity=1', { [`${PAGE}/6`]: { data: one } }, { permissions: ['legal.view'], ...options });

const ITS_OWN = version(1, null, '2026-12-20T08:00:00+00:00');
const mark = fromTheOfficer({ because: { code: 'contracts', en: 'Contracts to draft', ar: 'عقود تحتاج إلى مسودة' } });

test('a draft the legal officer drew up says so on its page, and only the versions after its first name a person', async () => {
    const text = await read(whole([version(2, 'Example writer', '2026-12-21T09:00:00+00:00'), ITS_OWN], { from_the_officer: mark, made_by: null }));

    inOrder(text, 'Example services contract', 'In work', 'Made by the legal officer on Dec 20, 2026, while it went through: Contracts to draft.', 'Open the run',
        'Example cleaning of one office.', 'Version 2 by Example writer', 'Version 1 by the legal officer');
    inOrder(await read(whole([ITS_OWN], { from_the_officer: mark, made_by: null }), { locale: 'ar' }), 'أنشأه المسؤول القانوني في', 'عقود تحتاج إلى مسودة', 'كتبها المسؤول القانوني في');

    const theirs = await read(whole([version(1, 'Example writer', '2026-12-20T08:00:00+00:00')]));
    assert.match(theirs, /Version 1 by Example writer/);
    assert.ok(!theirs.includes('the legal officer'), 'one a person began says nothing of it');
});

test('the list of drafts names the legal officer where it wrote the newest words', async () => {
    const listed = (rows) => ({ data: rows, meta: { legal_entity_id: 1, total: rows.length, page: 1, per_page: 25, last_page: 1, open: { drafts: rows.length, templates: 0 }, begin: null } });
    const text = await visit('/legal/documents/contracts?entity=1', {
        [PAGE]: ({ query }) => listed(query.get('kind') === 'draft' ? [
            row([ITS_OWN]), row([version(1, 'Example writer', '2026-12-19T09:00:00+00:00')], { id: 7, title: 'Example lease', title_ar: 'إيجار مثال' }),
        ] : []),
    }, { permissions: ['legal.view'] });

    inOrder(text, 'Contracts that are being written, one draft for each.', 'Example services contract', 'Legal officer', 'Example lease', 'Example writer');
});

test('an open place written in both languages of a draft stands once, in the language that is read', async () => {
    const place = (words, language) => ({ name: words, key: null, called: { en: words, ar: words }, languages: [language], clauses: ['c1'] });
    const open = { places: [place('Days of the visits', 'en'), place('أيام الزيارات', 'ar')], unwritten: [] };
    const draft = whole([ITS_OWN], { language: 'both', open_places: 2, open });

    const english = await read(draft);
    assert.match(english, /Days of the visits/);
    assert.doesNotMatch(english, /أيام الزيارات/);
    assert.match(await read(draft, { locale: 'ar' }), /أيام الزيارات/);
});

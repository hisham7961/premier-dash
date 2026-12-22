/*
 * What the pages about official texts make of the server's answers.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import '../testing/openPage.mjs';
import { source, step } from '../testing/legalSources.mjs';

const { byUrgency, daysCovered, howItDiffers, languageName, placeName, sourceBody, stepBody, stepFields } = await import('./legalSources.js');
const { setLocale, t, tn } = await import('../i18n/index.js');
setLocale('en', true);
const words = { t, tn, locale: 'en' };

test('sources that want somebody come first, and those read on time last', () => {
    const rows = [
        source({ id: 1, name: 'B', health: 'current' }), source({ id: 2, name: 'A', health: 'current' }), source({ id: 3, health: 'not_watched' }),
        source({ id: 4, health: 'overdue' }), source({ id: 5, health: 'out_of_reach' }), source({ id: 6, health: 'current', undecided_changes: 2 }),
    ];

    assert.deepEqual(byUrgency(rows, 'en').map(({ id }) => id), [6, 5, 4, 3, 2, 1]);
});

test('how two texts differ names only what did, and says so where only fingerprints were compared', () => {
    assert.equal(howItDiffers({ changed: 2, added: 0, removed: 1 }, words), '2 passages changed, 1 passage taken out');
    assert.equal(howItDiffers(null, words), 'The words differ');
    assert.equal(howItDiffers({ changed: 0, added: 0, removed: 0 }, words), 'The words differ');
});

test('a text with no first day covers no days, and one with no last day still applies', () => {
    assert.equal(daysCovered(null, null, words), 'No day given');
    assert.equal(daysCovered('2026-01-01', null, words), 'From Jan 01, 2026');
    assert.match(daysCovered('2026-01-01', '2026-06-30', words), /^Jan 1\s–\sJun 30, 2026$/);
});

test('a source with no place is named by its country, and a code nobody knows stands as it is', () => {
    assert.equal(placeName(source(), 'ar'), 'الكويت');
    assert.equal(placeName(source({ jurisdiction: null, country_code: 'AE' }), 'en'), 'United Arab Emirates');
    assert.equal(languageName('ar', 'en'), 'Arabic');
    assert.equal(languageName('not a language', 'en'), 'not a language');
});

test('a place brings its country, and nothing is guessed for one that is not known', () => {
    const places = [{ id: 3, country_code: 'AE' }];

    assert.deepEqual(sourceBody({ name: 'Example', jurisdiction_id: '3' }, places), { name: 'Example', jurisdiction_id: 3, country_code: 'AE' });
    assert.deepEqual(sourceBody({ name: 'Example' }, places), { name: 'Example' });
});

test('what a rule should say is sent apart from why, and a rate is asked for only where the rule has one', () => {
    assert.deepEqual(stepBody({ kind: 'end_rule', what: 'It ends.', legal_rule_version_id: '70', effective_to: '2027-03-31' }), { kind: 'end_rule', what: 'It ends.', legal_rule_version_id: 70, proposed: { effective_to: '2027-03-31' } });
    assert.deepEqual(stepBody({ kind: 'review_rule', what: 'Read it.', legal_rule_version_id: '70' }), { kind: 'review_rule', what: 'Read it.', legal_rule_version_id: 70 });

    const kinds = ['review_rule', 'amend_rule', 'new_rule'].map((value) => ({ value, label: value }));
    const steps = [step(), step({ id: 3, rule: { version_id: 71, title: 'Return', title_ar: 'إقرار', rate: null } })];
    const rate = stepFields(kinds, steps, words).find(({ key }) => key === 'rate');
    assert.deepEqual(['70', '71'].map((id) => rate.when({ kind: 'amend_rule', legal_rule_version_id: id })), [true, false]);
    assert.deepEqual(stepFields(kinds, [], words)[0].options.map(({ value }) => value), ['new_rule']);
});

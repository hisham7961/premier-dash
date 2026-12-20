/*
 * "Nothing selected" and "everything selected" are not the same sentence.
 *
 * The dashboard's hero named its scope with
 *
 *     if (!scope.length || scope.length === auth.companies.length) return t('filters.allCompanies');
 *
 * and the left arm swallowed the right: with no company selected, `scope` is empty and the
 * label read "All companies" — in the largest words on the product's landing page, above a
 * "—" and a "Nothing here yet". An owner glancing at that reads "across all companies,
 * nothing was sold", where the truth is that nothing was asked.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

import { scopeNaming } from './scope.js';

const GRANTED = [{ id: 1 }, { id: 2 }, { id: 3 }];

test('an empty scope is its own case, not "all companies"', () => {
    assert.deepEqual(scopeNaming([], GRANTED), { kind: 'none', count: 0, id: null });
    assert.deepEqual(scopeNaming(null, GRANTED), { kind: 'none', count: 0, id: null });
    assert.deepEqual(scopeNaming(undefined, GRANTED), { kind: 'none', count: 0, id: null });
});

test('every company the reader may see is "all companies"', () => {
    assert.equal(scopeNaming([1, 2, 3], GRANTED).kind, 'all');
    // Order is not part of the question.
    assert.equal(scopeNaming([3, 1, 2], GRANTED).kind, 'all');
});

test('one company is named, several are counted', () => {
    assert.deepEqual(scopeNaming([2], GRANTED), { kind: 'one', count: 1, id: 2 });
    assert.deepEqual(scopeNaming([1, 3], GRANTED), { kind: 'some', count: 2, id: null });
});

test('a selection is not "all" of a grant that has not arrived', () => {
    /*
     * `auth.companies` is empty until `/auth/me` lands, and the old condition's right arm
     * would then be false for any real selection and true for none — the same collision in
     * the other direction. A selection against an unknown grant is a selection, not "all".
     */
    assert.equal(scopeNaming([1, 2], []).kind, 'some');
    assert.equal(scopeNaming([1], []).kind, 'one');
    assert.equal(scopeNaming([], []).kind, 'none');
});

test('the dashboard asks the function rather than comparing lengths itself', () => {
    const page = readFileSync(new URL('../pages/DashboardPage.vue', import.meta.url), 'utf8');

    assert.match(page, /scopeNaming\(meta\.value\?\.companies, auth\.companies\)/);
    // In code, not in the comment that explains why the comparison was wrong.
    const code = page
        .split('\n')
        .filter((line) => {
            const trimmed = line.trimStart();
            return !trimmed.startsWith('*') && !trimmed.startsWith('//') && !trimmed.startsWith('/*');
        })
        .join('\n');
    assert.ok(
        !/scope\.length === auth\.companies\.length/.test(code),
        'the hero compares lengths again, which is true when both are empty',
    );
    // And the two cases take different words.
    assert.match(page, /filters\.noCompanySelected/);
});

test('an unasked question is not drawn as an empty result', () => {
    /*
     * The second half. Beneath the hero the page rendered the generic empty state — "No
     * results" — about a question nobody put, which is a measured nought standing in for
     * missing data. The server already says `no_company_in_scope` on every figure in the
     * payload; the screen now says it in words.
     */
    const page = readFileSync(new URL('../pages/DashboardPage.vue', import.meta.url), 'utf8');

    assert.match(page, /v-else-if="noCompanySelected"/);
    assert.match(page, /dashboard\.noCompanySelectedBody/);

    for (const dictionary of ['en.js', 'ar.js']) {
        const words = readFileSync(new URL(`../i18n/${dictionary}`, import.meta.url), 'utf8');
        assert.match(words, /noCompanySelected:/, `${dictionary} has no label for an empty scope`);
        assert.match(words, /noCompanySelectedBody:/, `${dictionary} has no sentence for an empty scope`);
    }
});

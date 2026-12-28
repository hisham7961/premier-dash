/*
 * The three error columns say what they are errors IN.
 *
 * On an intermittent series the engine compares methods on the TOTAL over a held-out window of
 * several buckets rather than on a single bucket, because over one bucket a method with the rate
 * exactly right and one predicting nothing score alike. `Accuracy::basis` carries that sentence in
 * the payload and has a server-side test to prove it reaches `jsonSerialize()` — and neither
 * client rendered it. The owner of a slow-moving product read "RMSE 0.0000" in a column headed
 * RMSE, beside a dashed projection of 50, with nothing anywhere saying the figure was the error in
 * a two-bucket total. A zero error reads as a method that is never wrong.
 *
 * Sources rather than renders, which is how the web side is tested throughout: the page is read
 * and the bindings are looked for. Both places that print mae, mape or rmse have to print the
 * basis too — the facts card above the chart and the table of methods that were considered.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const PAGES = dirname(fileURLToPath(import.meta.url));
const source = readFileSync(join(PAGES, 'OutlookPage.vue'), 'utf8');

test('the Outlook page reads accuracy.basis in both languages', () => {
    assert.match(source, /projection\.value\?\.accuracy\?\.basis_ar/);
    assert.match(source, /projection\.value\?\.accuracy\?\.basis\b/);
});

test('the basis is rendered wherever the error figures are', () => {
    // Beside the line, among what is said of how sure it is, and over the table holding the mae / mape / rmse columns.
    const sure = source.slice(source.indexOf('const sure = computed('), source.indexOf('const basisNotes = computed('));
    assert.match(sure, /accuracyBasis\.value/, 'the reading beside the line does not say what its error is an error in');
    assert.match(source, /v-for="line in sure"[^>]*>\{\{ line \}\}/);

    const compared = source.slice(source.indexOf("t('outlook.considered')"));
    assert.match(compared.slice(0, compared.indexOf('<DataTable')), /v-for="line in basisNotes"[^>]*>\{\{ line \}\}/, 'the table of the methods does not say it');
    assert.match(source, /const basisNotes = computed\(\(\) => \[[^\]]*accuracyBasis\.value/);
});

test('the error columns are the ones the basis explains', () => {
    // If the columns are renamed or moved, this test should be revisited with them rather than
    // left asserting a binding beside figures that are no longer there.
    for (const key of ['mae', 'mape', 'rmse']) {
        assert.match(source, new RegExp(`key: '${key}'`), `the considered table still has a ${key} column`);
    }
});

test('a withheld band explains itself rather than falling back to the generic line', () => {
    // Where the server says WHY no band was drawn — a sparse series is compared on a window
    // total, so a per-bucket ribbon would be a spread of a different quantity — that sentence is
    // what the reader sees, and `outlook.noBand` is only the fallback.
    assert.match(
        source,
        /said\(projection\.value, 'interval_basis'\)\s*\|\|\s*t\('outlook\.noBand'\)/,
    );
});

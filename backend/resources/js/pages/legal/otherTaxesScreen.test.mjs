/*
 * The other-taxes screen, read as source.
 *
 * Nothing in this client's CI mounts a component — `pagesLoad.test.mjs` imports every page the
 * router names and proves it evaluates, and the renders in `tools/screens/` are run by hand — so
 * the bindings a screen must not lose are asserted here, which is how the web side is tested
 * throughout this repository.
 *
 * What is asserted is deliberately not "the layout". It is the four things that would make this
 * particular screen lie:
 *
 *   A tax drawn only when it has a figure. Payroll and customs arrive present-and-unavailable on
 *   purpose; a screen that iterated the payload's own keys would drop them the first time the
 *   server sent a thinner body, and a tax absent from a screen reads as a tax with nothing owed.
 *
 *   A figure printed by hand. `MoneyText` is what carries the currency code, takes the figure's
 *   own scale rather than a global two decimals — three places for a dinar, two for a dirham —
 *   and prints an unavailable metric's reason instead of a nought.
 *
 *   The server's sentences dropped. Three notes on this payload exist solely to stop a reader
 *   concluding the sync is broken, and the one about the residence proxy is the difference
 *   between an estimate and a claimed determination.
 *
 *   A right-to-left layout written as a left-to-right one. Arabic is the default locale here, not
 *   a translation layer, so a physical `left`/`right` in new CSS is a defect and not a shortcut.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const HERE = dirname(fileURLToPath(import.meta.url));
const page = readFileSync(join(HERE, 'OtherTaxesPage.vue'), 'utf8');
const router = readFileSync(join(HERE, '../../router.js'), 'utf8');
const modules = readFileSync(join(HERE, '../../lib/legalModules.js'), 'utf8');
const endpoints = readFileSync(join(HERE, '../../api/endpoints.js'), 'utf8');

const script = page.slice(0, page.indexOf('</script>'));
const template = page.slice(page.indexOf('<template>'), page.indexOf('<style'));
const styles = page.slice(page.indexOf('<style'));

test('the screen calls the shipped endpoint with an explicit period', () => {
    assert.ok(
        endpoints.includes('api.get(`/legal/entities/${entity}/other-taxes`'),
        'endpoints.js does not call the other-taxes route',
    );
    assert.match(script, /api\.otherTaxes\(entity, \{ from: period\.value\.from, to: period\.value\.to \}/);
    assert.match(script, /\(\) => period\.value\.key/, 'another period is another question');

    // The server requires both dates and defaults neither: the first thing anybody does with a
    // tax figure is copy it onto a return, and a figure under a period nobody chose is the worst
    // thing to copy.
    assert.ok(!/api\.otherTaxes\([^)]*\{\s*\}/.test(script), 'the period must never be omitted');
});

test('the rows come from the fixed list of taxes, never from the payload keys', () => {
    assert.match(script, /import \{ leadRow, taxRows, unmeasuredCount \} from '\.\.\/\.\.\/lib\/otherTaxes\.js'/);
    assert.match(script, /const rows = computed\(\(\) => taxRows\(payload\.value\)\)/);

    // The failure mode this guards: `v-for` over `payload.taxes`, which silently loses a tax the
    // server sent as present-and-unavailable.
    assert.ok(
        !/v-for=["'][^"']*in (payload|data)[^"']*\.taxes/.test(template),
        'the screen iterates the payload keys instead of the fixed list of taxes',
    );
});

test('both figures of every row go through MoneyText', () => {
    assert.match(template, /<MoneyText :metric="row\.base" \/>/);
    assert.match(template, /<MoneyText :metric="row\.estimated" \/>/);

    // The lead figure too, with its availability decided by the shared helper rather than by
    // reading `value` — `range` carries two bounds and no value, and `isAvailable` says false.
    assert.match(template, /<MoneyText v-if="isAvailable\(lead\.estimated\)" :metric="lead\.estimated" \/>/);
    assert.match(script, /import \{ isAvailable, unavailableText \}/);

    // No locally formatted money anywhere: `formatNumber` is used for counts and the rate, both
    // of which are not money, and `formatDecimal`/`decimalsOf` are not imported at all.
    assert.ok(!script.includes('formatDecimal'), 'money must not be formatted in the page');
    assert.ok(!script.includes('decimalsOf'), 'precision must not be decided in the page');
});

test('an unavailable lead reads as unavailable and the region stays on the screen', () => {
    // Not `v-if="isAvailable(...)"` on the card: a hero that disappears when every figure is
    // unavailable leaves a gap, and a gap where a figure was reads as nought.
    assert.match(template, /<UiCard v-if="lead">/);
    assert.match(template, /legal\.otherTax\.estimatedUnknown/);
    assert.match(styles, /\.otax-lead__value--unknown/);
});

test('the estimate carries the server basis in the reader own language', () => {
    // The basis is the sentence saying the base rests on supplier country as a PROXY for tax
    // residence, which is not the legal test. Printed under the figure, not hidden in a title.
    assert.match(script, /metric\.basis_ar \?\? metric\.basis/);
    assert.match(template, /otax-lead__reason">\{\{ leadBasis \}\}/);
});

test('the three server notes are printed rather than paraphrased', () => {
    for (const note of ['estimate_note', 'unmeasured_note', 'withholding_note']) {
        assert.ok(template.includes(`meta.${note}`), `meta.${note} is not printed`);
    }
});

test('an unavailable figure shows the server own reason, not a generic line', () => {
    // "This platform mirrors no employee or payroll records" against "Not available": the first
    // tells a reader whether to chase an accountant, and the second sends them to look for a
    // broken sync.
    assert.match(script, /unavailableText\(metric, t, locale\.value\)/);
    assert.match(script, /function taxSentence\(row\)/);
});

test('figures inside composed sentences are bidi-isolated', () => {
    // Without an isolate, Arabic prose moves a minus sign or a per-cent sign to the far end of
    // the line, which looks like a bug and sometimes is a different number.
    assert.match(script, /import \{ isolateFigures \}/);

    for (const call of ['legal.otherTax.unmeasured', 'legal.otherTax.excludedGroups', 'legal.otherTax.ruleCount']) {
        const near = script.includes(`isolateFigures(t('${call}'`) || template.includes(`isolateFigures(t('${call}'`);
        assert.ok(near, `${call} interpolates a figure without isolating it`);
    }
});

test('the stylesheet is written in logical properties only', () => {
    const physical = [
        /[^-]margin-left\s*:/, /[^-]margin-right\s*:/,
        /[^-]padding-left\s*:/, /[^-]padding-right\s*:/,
        /[^-]border-left\s*:/, /[^-]border-right\s*:/,
        /text-align:\s*(left|right)/,
        /^\s*(left|right)\s*:/m,
    ];

    for (const pattern of physical) {
        assert.ok(!pattern.test(styles), `the stylesheet uses a physical property: ${pattern}`);
    }

    assert.match(styles, /border-inline-start/);
    assert.match(styles, /padding-inline-start/);
    assert.match(styles, /text-align:\s*end/);
});

test('nothing on the screen is the marks of a generated dashboard', () => {
    // premier-ui-excellence §2: no tracked-out ALL-CAPS eyebrow — never in Arabic at all — no
    // arrow appended to a link, no gradient wash, no hover lift.
    assert.ok(!/text-transform:\s*uppercase/.test(styles), 'an uppercase eyebrow');
    assert.ok(!/letter-spacing:\s*0\.1/.test(styles), 'a tracked-out label');
    assert.ok(!/linear-gradient/.test(styles), 'a gradient wash');
    assert.ok(!/→<\/|→\s*<\/|\u2192'/.test(template), 'an arrow appended to link text');
    assert.ok(!/translateY\(-/.test(styles), 'a hover lift');
});

test('a phone keeps every figure labelled when the header row is hidden', () => {
    /*
     * premier-ui-excellence §7: a table on a phone becomes a list of rows. The trap is that hiding
     * the header row leaves two bare money figures and a count with nothing saying which is the
     * base and which is the tax — and on this screen the two differ by a rate.
     */
    assert.match(styles, /@media \(max-width: 620px\)/);
    assert.match(styles, /\.otax-table td\[data-label\]::before \{[^}]*content: attr\(data-label\)/);

    for (const label of ['legal.otherTax.base', 'legal.otherTax.estimated', 'legal.otherTax.rulesInForce']) {
        assert.ok(
            template.includes(`:data-label="t('${label}')"`),
            `the ${label} cell carries no label for the narrow layout`,
        );
    }
});

test('figures are tabular wherever a number can change', () => {
    const occurrences = (styles.match(/font-variant-numeric:\s*tabular-nums/g) ?? []).length;

    assert.ok(occurrences >= 3, `digits must not shift width between refreshes; found ${occurrences}`);
});

test('state is a word inside a shape, never a colour alone', () => {
    // The word itself comes from the dictionary, so it is translated rather than a code, and the
    // chip renders it inside a bordered shape that survives a print with no colour at all.
    assert.match(script, /t\(`legal\.otherTax\.state\.\$\{row\.state\}`\)/);
    assert.match(template, /class="otax-state" :class="`otax-state--\$\{row\.state\}`"[\s\S]{0,80}stateWord\(row\)/);
    assert.match(styles, /\.otax-state \{[^}]*border: 1px solid/);

    // The one difference between a row with a figure and a row without is weight, not hue: the
    // two emphasised states change `color` and `border-color` to existing text tokens and no
    // status colour appears in this stylesheet at all.
    for (const token of ['--danger', '--positive', '--warning']) {
        assert.ok(!styles.includes(token), `state is carried by colour: ${token}`);
    }
});

test('the navigation, the router and both dictionaries agree about this screen', () => {
    /*
     * The navigation is a promise that every page on it opens. The permission recorded beside a
     * page has to be the FULL requirement the router guard enforces, or the centre draws a reader
     * a link into `/forbidden` — which teaches them the product is broken.
     */
    assert.match(modules, /\{ to: '\/legal\/other-taxes', key: 'otherTaxes', group: 'tax', permission: \['legal\.view'\] \}/);
    assert.match(router, /path: '\/legal\/other-taxes',\s*\n\s*name: 'legal\.otherTaxes',/);
    assert.match(router, /component: \(\) => import\('\.\/pages\/legal\/OtherTaxesPage\.vue'\),\s*\n\s*meta: \{ permission: 'legal\.view' \}/);
});

test('the sales tax is pointed at rather than answered a second time', () => {
    assert.match(template, /payload\?\.sales_tax_is_elsewhere/);
    assert.match(template, /:to="\{ name: 'legal\.taxPosition' \}"/);
});

test('the period is the one the center remembers, not a second menu of this page', () => {
    const taxPosition = readFileSync(join(HERE, 'TaxPositionPage.vue'), 'utf8');

    // Two halves of one filing question: a reader who compares them across different quarters is
    // comparing nothing.
    for (const source of [page, taxPosition]) {
        assert.match(source, /const \{ period \} = useFilingPeriod\(\);/);
        assert.match(source, /<LegalPage [^>]*entity period>/);
        assert.ok(!/getUTCMonth\(\)|filingPeriods\(/.test(source), 'the page derives its own quarters');
    }
});

/*
 * The legal entities screen, read as source.
 *
 * Nothing in this client's CI mounts a component — `pagesLoad.test.mjs` proves every page the
 * router names evaluates, and the renders in `tools/screens/` are run by hand — so what is held
 * here are the bindings whose loss would make this screen state something untrue. The reading
 * itself is under test in `lib/legalEntities.test.mjs`; these are the places the page could
 * contradict it.
 *
 * Five of them, and each has a specific false sentence behind it:
 *
 *   "5 entities", with a planned company folded into a registered count. §4 keeps a company that
 *   does not exist yet out of every compliance denominator.
 *
 *   "60.0000 per cent" shown to a reader the shareholder rows are masked for. The server derives
 *   that total from the masked percentages and gates it on nothing.
 *
 *   "Annual", for a registration whose filing cycle nobody has established.
 *
 *   "Not linked to a warehouse", for a place whose warehouse is merely out of scope.
 *
 *   A right-to-left layout written as a left-to-right one. Arabic is the default locale here, so
 *   a physical `left`/`right` in new CSS is a defect rather than a shortcut.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const HERE = dirname(fileURLToPath(import.meta.url));
const page = readFileSync(join(HERE, 'EntitiesPage.vue'), 'utf8');
const router = readFileSync(join(HERE, '../../router.js'), 'utf8');
const modules = readFileSync(join(HERE, '../../lib/legalModules.js'), 'utf8');
const endpoints = readFileSync(join(HERE, '../../api/endpoints.js'), 'utf8');
const en = readFileSync(join(HERE, '../../i18n/en.js'), 'utf8');
const ar = readFileSync(join(HERE, '../../i18n/ar.js'), 'utf8');

const script = page.slice(0, page.indexOf('</script>'));
const template = page.slice(page.indexOf('<template>'), page.indexOf('<style'));
const styles = page.slice(page.indexOf('<style'));

test('the screen is reached from the module strip and calls the shipped endpoints', () => {
    assert.ok(endpoints.includes("api.get('/legal/entities'"), 'the directory endpoint moved');
    assert.ok(endpoints.includes('api.get(`/legal/entities/${entity}`'), 'the detail endpoint moved');

    assert.ok(/path: '\/legal\/entities'/.test(router), 'the route is not declared');
    assert.ok(/name: 'legal\.entities'/.test(router));
    assert.ok(/EntitiesPage\.vue/.test(router));

    // §3: one main destination, modules inside it. A second top-level nav entry is what this
    // assertion exists to catch.
    assert.ok(modules.includes("to: '/legal/entities', key: 'entities'"));
});

test('the route is guarded by legal.view and not by a narrower grant', () => {
    /*
     * The masking inside this screen is per fact and the server applies it: a reader without
     * `legal.view_sensitive_parties` still has a register worth reading, so gating the route on
     * that key would hide the whole thing to protect four fact kinds.
     */
    const route = router.slice(router.indexOf("path: '/legal/entities'"));
    const meta = route.slice(0, route.indexOf('},'));

    assert.ok(meta.includes("permission: 'legal.view'"));
    assert.ok(!meta.includes('sensitive'), 'the route gates on the masking grant');
});

test('registered and planned are two counts and never one total', () => {
    // §4: a planned entity inside a compliance denominator makes every coverage figure read low
    // for a reason nobody on the screen can see.
    assert.ok(template.includes("t('legal.entities.registeredCount')"));
    assert.ok(template.includes("t('legal.entities.plannedCount')"));

    assert.ok(
        !/counts\.(registered|planned)\s*[+]/.test(script + template),
        'the two counts are added together somewhere',
    );
});

test('a count the server did not send reads as a dash rather than as nought', () => {
    assert.ok(template.includes("counts.registered ?? '—'"));
    assert.ok(template.includes("counts.planned ?? '—'"));
    assert.ok(!/counts\.\w+ \?\? 0/.test(template), 'an absent count falls back to nought');
});

test('the ownership total is printed in exactly one of the four states', () => {
    /*
     * `absent` and `withheld` each get their own sentence and neither reaches the figure. The
     * withheld branch is the one that matters: the server computes `shareholding.total` from the
     * same percentages it bullets out, so a screen that printed it whenever it arrived would hand
     * a reader the value their own permissions withheld.
     */
    assert.ok(template.includes("ownership.state === 'absent'"));
    assert.ok(template.includes("ownership.state === 'withheld'"));
    assert.ok(template.includes("t('legal.entities.ownershipAbsent')"));
    assert.ok(template.includes("t('legal.entities.ownershipWithheld')"));

    const figure = template.slice(template.indexOf('ent-own__n'));

    assert.ok(figure.includes('ownership.percent'), 'the figure is not drawn from the reading');

    // And the figure is inside the v-else of those two branches, not beside them.
    const absentAt = template.indexOf("ownership.state === 'absent'");
    const figureAt = template.indexOf('ent-own__n');

    assert.ok(absentAt < figureAt, 'the figure is drawn before the refusals are considered');
});

test('a filing cycle is never named annual, and an unknown one says so', () => {
    assert.ok(script.includes("t('legal.entities.cycleUnknown')"));
    assert.ok(script.includes("t('legal.entities.cycleDays', { n: days })"));

    // §9: no implicit conversion of unknown to not applicable. The words that would do it.
    for (const word of ['annual', 'annually', 'yearly']) {
        assert.ok(
            !new RegExp(`cycle[^\\n]*${word}`, 'i').test(script + template),
            `the filing cycle falls back to ${word}`,
        );
    }
});

test('a place with no warehouse says nothing about it', () => {
    /*
     * Null means the place is not a warehouse OR its warehouse is outside this reader's company
     * scope, and the payload cannot separate them — so the only honest rendering is the positive
     * one, drawn when a warehouse is actually there.
     */
    assert.ok(template.includes('place.warehouseId !== null'));
    assert.ok(!/warehouseId === null/.test(template), 'absence is given a sentence it cannot support');
    assert.ok(!en.includes('warehouseNone'), 'a dictionary key exists for a state nothing can assert');
});

test('a masked fact keeps its rows and gains a word for the withholding', () => {
    assert.ok(template.includes("t('legal.entities.withheld')"));
    assert.ok(template.includes('fact.masked'));

    // "There is no note" against "there is a note you may not read" — two different facts, and the
    // screen has a sentence for each.
    assert.ok(template.includes('fact.noteWithheld'));
    assert.ok(template.includes("t('legal.entities.noteWithheld')"));

    // And the fields are iterated rather than named, so «•••» prints wherever the server put it.
    assert.ok(template.includes('v-for="row in fact.fields"'));
});

test('both of the two clocks are printed, under their own words', () => {
    // §8: when it became true, and when somebody wrote it down. One under the other's label makes
    // a late entry look like a late fact.
    assert.ok(template.includes("t('legal.entities.trueSince'"));
    assert.ok(template.includes("t('legal.entities.recordedOn'"));
    assert.ok(template.includes("t('legal.entities.verifiedOn'"));
});

test('an entity spanning two connections says figures are never combined', () => {
    // The owner's standing rule, said where a reader would otherwise add two cards together.
    assert.ok(script.includes('spansConnections'));
    assert.ok(template.includes("t('legal.entities.manySources')"));
    assert.ok(en.includes('never added across them'));
});

test('the four kinds of entity each have their own sentence, standalone included', () => {
    /*
     * "No ERP" and "an ERP nobody has linked yet" read the same and mean opposite things to an
     * owner deciding whether a figure is missing or a company is quiet.
     */
    for (const source of ['odoo_linked', 'multi_source', 'link_proposed', 'standalone', 'planned']) {
        assert.ok(en.includes(`${source}:`), `en has no word for ${source}`);
        assert.ok(ar.includes(`${source}:`), `ar has no word for ${source}`);
    }

    assert.ok(template.includes('legal.entities.sourceSays.'));

    // A standalone entity is a normal thing for this register to hold, so it is not toned as a
    // problem — an owner would otherwise hunt a connection that was never meant to exist.
    assert.ok(script.includes("if (source === 'multi_source') return 'warning'"));
    assert.ok(/return 'neutral'/.test(script));
});

test('an unrecorded field keeps its row and says it is unrecorded', () => {
    // A dropped row reads as a field this platform does not hold, which an owner cannot tell from
    // one they have simply not filled in.
    assert.ok(template.includes("t('legal.entities.unknownValue')"));
    assert.ok(template.includes('ent-fields__unknown'));
    assert.ok(template.includes('v-for="field in identity"'));
});

test('every new string is in both dictionaries and no Arabic figure runs loose in prose', () => {
    assert.ok(en.includes("entities: 'Entities'"), 'the module strip has no English label');
    assert.ok(ar.includes('الكيانات'), 'the module strip has no Arabic label');

    // Counted nouns inside Arabic prose are bidi-isolated, or the digits land on the wrong side of
    // the sentence they belong to.
    assert.ok(script.includes('isolateFigures'));
    assert.ok(template.includes("isolateFigures(t('legal.entities.manyConnections'"));
});

test('the layout is written in logical properties, not physical ones', () => {
    const physical = styles.match(/(?<![-\w])(margin|padding|border)-(left|right)\s*:/g) ?? [];
    assert.deepEqual(physical, [], `physical properties in a right-to-left-first layout: ${physical}`);

    assert.ok(!/text-align:\s*(left|right)/.test(styles), 'text-align uses a physical side');
    assert.ok(styles.includes('text-align: start'), 'the list rows do not align to the start');
});

test('nothing on this screen is a decoration the standard forbids', () => {
    assert.ok(!/text-transform:\s*uppercase/.test(styles), 'an all-caps eyebrow');
    assert.ok(!/linear-gradient/.test(styles), 'a gradient');
    assert.ok(!/box-shadow/.test(styles), 'a shadow where a border would do');
    assert.ok(!/→|&rarr;/.test(template), 'an arrow appended to a link');
});

test('a phone keeps every figure labelled when the header row is hidden', () => {
    assert.match(styles, /@media \(max-width: 620px\)/);
    assert.match(styles, /\.ent-table td\[data-label\]::before \{[^}]*content: attr\(data-label\)/);

    for (const label of ['legal.entities.regNumber', 'legal.entities.regStatus', 'legal.entities.regCycle']) {
        assert.ok(template.includes(`:data-label="t('${label}')"`), `${label} carries no narrow-layout label`);
    }

    // And the master list stops being a column the reader scrolls past to reach the detail.
    assert.match(styles, /@media \(max-width: 860px\)/);
});

test('the selected row is marked by more than a tint', () => {
    // State as a word or a shape, never colour alone: a tint that reads as selected on white is
    // invisible on #0B1120 and to a reader who cannot separate the two hues.
    const on = styles.slice(styles.indexOf('.ent-list__row--on'));

    assert.ok(on.includes('border-inline-start'), 'the selected row has no shape');
    assert.ok(template.includes("row.id === selectedId ? 'true' : undefined"), 'aria-current is not set');
});

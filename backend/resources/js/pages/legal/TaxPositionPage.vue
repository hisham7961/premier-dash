<script setup>
/*
 * The tax position — V4 §§10 and 12, inside the Legal & Compliance Center (§3).
 *
 * One screen, two columns of meaning, and the whole design is about not letting them merge.
 * **What the books recorded** is tax Odoo posted. **What a rule says** is this platform's
 * arithmetic over an approved rule version. A screen that set them side by side in identical
 * tiles would invite a reader to treat the second as a measurement, which is the single
 * substitution the engine behind it exists to prevent — so the recorded figure is the lead, the
 * estimate sits beside it under its own heading, and the estimate carries its badge and its basis
 * everywhere it appears.
 *
 * ## Why this screen has its own period control
 *
 * Every other screen takes the shared analytics range. A tax position does not, and that is
 * deliberate: a filing period is a calendar quarter or a calendar year, and "last 30 days" is
 * not a period anybody files. The server refuses to default the period at all for the same
 * reason — the first thing anyone does with a tax figure is copy it onto a return, and a figure
 * under a period nobody chose is the worst thing to copy. So the picker offers quarters and
 * years, and the chosen one is printed above the figures.
 *
 * ## Why the entity is chosen here and not by the company selector
 *
 * A tax position is a filing position: it belongs to the legal person that files, not to a
 * selection of ERP companies. Which of the entity's companies are counted is the server's answer
 * and not the reader's — only verified links — and the count excluded as merely proposed is
 * printed, because a figure over three of five companies that does not say so will be read as
 * covering all five.
 *
 * ## The two bases are kept apart in words
 *
 * `taxable_base` exists only where a tax applied; `sales_base` covers the sale either way. A
 * reader comparing them is owed that sentence or a difference between them reads as an error in
 * one of them, so the server's own note is printed rather than paraphrased.
 */
import { computed } from 'vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import MetricTile from '../../components/MetricTile.vue';
import MoneyText from '../../components/MoneyText.vue';
import ResourceState from '../../components/ResourceState.vue';
import UiCard from '../../components/UiCard.vue';
import { legal as api } from '../../api/endpoints.js';
import { useEntityResource, useFilingPeriod } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { isAvailable, unavailableText } from '../../lib/metric.js';
import { formatList, formatNumber } from '../../lib/format.js';
import { filingPeriodLabel } from '../../lib/filingPeriods.js';
import { isolateFigures } from '../../components/figureText.js';

const { t, locale } = useI18n();

const { period } = useFilingPeriod();

/* A year is an identifier, not a quantity: `2026`, never `2,026`. */
const periodLabel = computed(() => filingPeriodLabel(period.value, t));

const position = useEntityResource(
    (entity, signal) => api.taxPosition(entity, { from: period.value.from, to: period.value.to }, signal),
    () => period.value.key,
);

const payload = computed(() => position.data.value?.data ?? null);
const meta = computed(() => position.data.value?.meta ?? null);
const figures = computed(() => payload.value?.figures ?? {});
const basis = computed(() => payload.value?.basis ?? null);
const classification = computed(() => payload.value?.classification ?? null);

const net = computed(() => figures.value.tax_net ?? null);
const estimated = computed(() => figures.value.tax_estimated ?? null);
const difference = computed(() => figures.value.estimate_difference ?? null);

/*
 * The sentence under a figure. The server sends its own reason in both languages for an
 * unavailable figure and its own basis for an estimate, and either is more specific than
 * anything this file could compose — so both are preferred over a local phrase.
 */
function reasonFor(metric) {
    if (!metric) return null;
    if (metric.state === 'unavailable') return unavailableText(metric, t, locale.value);
    if (metric.state === 'estimated') {
        return locale.value === 'ar' ? (metric.basis_ar ?? metric.basis) : metric.basis;
    }

    return null;
}

/*
 * The basis of an estimate, and only that.
 *
 * `MetricTile` already prints an unavailable figure's own reason inside the tile, and it draws an
 * estimate as a badge with no sentence — so a row under the tiles that handled both printed the
 * refusal twice and the basis once. This is the half the tile does not say.
 */
function basisFor(metric) {
    return metric?.state === 'estimated' ? reasonFor(metric) : null;
}

const netReason = computed(() => reasonFor(net.value));
const estimatedBasis = computed(() => basisFor(estimated.value));
const differenceBasis = computed(() => basisFor(difference.value));

const RECORDED = [
    ['tax_collected', 'collected'],
    ['tax_paid', 'paid'],
    ['taxable_base', 'taxableBase'],
    ['sales_base', 'salesBase'],
];

const COVERAGE = [
    ['base_at_a_decided_rate', 'baseDecided'],
    ['base_without_a_decided_rate', 'baseUndecided'],
];

function tiles(group) {
    return group.map(([key, label]) => ({
        key,
        label: t(`legal.tax.${label}`),
        metric: figures.value[key] ?? null,
    }));
}

const recorded = computed(() => tiles(RECORDED));
const coverage = computed(() => tiles(COVERAGE));

const countOf = (n) => formatNumber(n ?? 0, { locale: locale.value, decimals: 0 });

/*
 * The denominator, in whole sentences rather than fragments the template puts in order. Arabic
 * and English do not order this sentence the same way, and a figure inside Arabic prose has to be
 * isolated or the bidirectional algorithm moves its sign to the far end.
 */
const scopeLines = computed(() => {
    if (!basis.value) return [];

    const lines = [isolateFigures(t('legal.tax.companiesCounted', {
        n: countOf(basis.value.companies_counted),
    }))];

    if (basis.value.companies_excluded_unverified > 0) {
        lines.push(isolateFigures(t('legal.tax.companiesExcluded', {
            n: countOf(basis.value.companies_excluded_unverified),
        })));
    }

    lines.push(isolateFigures(t('legal.tax.shapesCovered', {
        covered: countOf(basis.value.sale_shapes_decided),
        total: countOf(basis.value.sale_shapes),
    })));

    return lines;
});

/** Every rate asked, not only the ones that answered: §33's reproducibility, on the screen. */
const ratesInForce = computed(() => basis.value?.rates_in_force ?? []);

const attributesRead = computed(() => (basis.value?.sale_attributes_read ?? [])
    .map((key) => t(`legal.tax.attribute.${key}`)));

const shapes = computed(() => classification.value?.shapes ?? []);

/** A shape's attributes as "label: value" pairs, so a row says what it is without a wide table. */
function describe(shape) {
    return Object.entries(shape.attributes ?? {}).map(([key, value]) => ({
        key,
        label: t(`legal.tax.attribute.${key}`),
        value: value === null || value === '' ? t('legal.tax.attributeMissing') : String(value),
    }));
}

function shapeState(shape) {
    return t(`legal.tax.state.${shape.state}`);
}

function shapeReason(shape) {
    return locale.value === 'ar' ? (shape.reason_ar ?? shape.reason) : shape.reason;
}

function rateText(rate) {
    return isolateFigures(`${formatNumber(rate, { locale: locale.value, decimals: 2 })}%`);
}
</script>

<template>
  <LegalPage :title="t('legal.tax.title')" :subtitle="t('legal.tax.subtitle')" entity period>
    <ResourceState :resource="position">
      <!--
        The lead. What this entity owes the authority on its own records — a figure Odoo
        posted, set large and alone, because it is the one figure on this screen that is a
        measurement rather than an interpretation.
      -->
      <UiCard>
        <div class="tax-lead">
          <div class="tax-lead__figure">
            <p class="tax-lead__label">{{ t('legal.tax.netLabel') }}</p>
            <!--
              `MoneyText` and not a hand-formatted string: it carries the currency code, takes
              the figure's own scale rather than a global two decimals, and isolates the
              amount so a code or a minus sign cannot travel to the far end of an Arabic line.
            -->
            <p class="tax-lead__value" :class="{ 'tax-lead__value--unknown': !isAvailable(net) }">
              <MoneyText v-if="isAvailable(net)" :metric="net" />
              <template v-else>{{ t('legal.tax.netUnknown') }}</template>
            </p>
            <p v-if="netReason" class="tax-lead__reason">{{ netReason }}</p>
          </div>

          <div class="tax-lead__scope">
            <p class="tax-lead__period">{{ periodLabel }}</p>
            <ul class="tax-lead__lines figures">
              <li v-for="line in scopeLines" :key="line">{{ line }}</li>
            </ul>
            <p v-if="meta?.recorded_note" class="tax-lead__note">{{ meta.recorded_note }}</p>
          </div>
        </div>
      </UiCard>

      <section class="tax-group" :aria-label="t('legal.tax.whatWasRecorded')">
        <h2 class="tax-group__heading">{{ t('legal.tax.whatWasRecorded') }}</h2>
        <div class="tax-tiles">
          <!--
            No `compact`. Abbreviation belongs on a tile a reader glances at; every figure
            here is one somebody copies onto a return or reads aloud to an accountant, and
            `18.4K` is not a number you can do either with.
          -->
          <MetricTile
            v-for="tile in recorded"
            :key="tile.key"
            :label="tile.label"
            :metric="tile.metric"
            kind="money"
          />
        </div>
        <p v-if="meta?.base_note" class="tax-group__note">{{ meta.base_note }}</p>
      </section>

      <!--
        The estimate, under its own heading and never in the row above. It is an
        interpretation of approved rules, and the badge `MetricTile` draws for an estimate is
        not enough on its own — the heading says what kind of figure this whole region holds.
      -->
      <section class="tax-group" :aria-label="t('legal.tax.whatARuleSays')">
        <h2 class="tax-group__heading">{{ t('legal.tax.whatARuleSays') }}</h2>
        <p v-if="meta?.estimate_note" class="tax-group__note">{{ meta.estimate_note }}</p>

        <div class="tax-tiles">
          <MetricTile :label="t('legal.tax.estimated')" :metric="estimated" kind="money" />
          <MetricTile :label="t('legal.tax.difference')" :metric="difference" kind="money" />
        </div>

        <p v-if="estimatedBasis" class="tax-group__why">
          <span class="tax-group__why-label">{{ t('legal.tax.estimated') }}</span>
          <span>{{ estimatedBasis }}</span>
        </p>
        <p v-if="differenceBasis" class="tax-group__why">
          <span class="tax-group__why-label">{{ t('legal.tax.difference') }}</span>
          <span>{{ differenceBasis }}</span>
        </p>

        <div class="tax-tiles tax-tiles--coverage">
          <MetricTile
            v-for="tile in coverage"
            :key="tile.key"
            :label="tile.label"
            :metric="tile.metric"
            kind="money"
          />
        </div>
      </section>

      <!--
        Which rules were asked, whether or not they answered. §33 asks an approved rule
        version's calculations to be reproducible, and a reader checking this period needs the
        version ids, not only the rate that won.
      -->
      <section class="tax-group" :aria-label="t('legal.tax.rulesAsked')">
        <h2 class="tax-group__heading">{{ t('legal.tax.rulesAsked') }}</h2>

        <p v-if="ratesInForce.length === 0" class="tax-group__note">{{ t('legal.tax.noRates') }}</p>
        <table v-else class="tax-table">
          <thead>
            <tr>
              <th scope="col">{{ t('legal.tax.ruleKey') }}</th>
              <th scope="col" class="tax-table__num">{{ t('legal.tax.rate') }}</th>
              <th scope="col" class="tax-table__num">{{ t('legal.tax.ruleVersion') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in ratesInForce" :key="row.rule_version_id">
              <td><code class="tax-table__key">{{ row.rule_key }}</code></td>
              <td class="tax-table__num">{{ rateText(row.rate) }}</td>
              <td class="tax-table__num">{{ countOf(row.rule_version_id) }}</td>
            </tr>
          </tbody>
        </table>

        <p v-if="attributesRead.length > 0" class="tax-group__note">
          {{ t('legal.tax.attributesRead') }} {{ formatList(attributesRead, locale) }}
        </p>
      </section>

      <!--
        The group-by-group answer: what the rules said about each distinct shape of sale. This
        is what makes the estimate checkable rather than merely plausible, and it is the only
        place a curator can see why a pack left part of a period unplaced.
      -->
      <section class="tax-group" :aria-label="t('legal.tax.shapes')">
        <h2 class="tax-group__heading">{{ t('legal.tax.shapes') }}</h2>

        <p v-if="classification?.state === 'not_permitted'" class="tax-group__note">
          {{ locale === 'ar' ? classification.reason_ar : classification.reason }}
        </p>
        <p v-else-if="shapes.length === 0" class="tax-group__note">{{ t('legal.tax.noShapes') }}</p>

        <ul v-else class="tax-shapes">
          <li v-for="(shape, index) in shapes" :key="index" class="tax-shapes__row">
            <div class="tax-shapes__head">
              <span class="tax-shapes__state" :class="`tax-shapes__state--${shape.state}`">
                {{ shapeState(shape) }}
              </span>
              <span v-if="shape.rule_key" class="tax-shapes__rule">
                <code class="tax-table__key">{{ shape.rule_key }}</code>
                <span class="figures">{{ rateText(shape.rate) }}</span>
              </span>
              <span class="tax-shapes__base figures">
                <MoneyText v-if="isAvailable(shape.base)" :metric="shape.base" />
                <template v-else>{{ unavailableText(shape.base, t, locale) }}</template>
              </span>
              <span class="tax-shapes__lines figures">
                {{ isolateFigures(t('legal.tax.lines', { n: countOf(shape.lines) })) }}
              </span>
            </div>

            <dl v-if="describe(shape).length > 0" class="tax-shapes__attrs">
              <template v-for="pair in describe(shape)" :key="pair.key">
                <dt>{{ pair.label }}</dt>
                <dd>{{ pair.value }}</dd>
              </template>
            </dl>

            <p v-if="shapeReason(shape)" class="tax-shapes__why">{{ shapeReason(shape) }}</p>

            <p v-if="shape.agreed_with?.length" class="tax-shapes__why">
              {{ t('legal.tax.agreedWith') }} {{ formatList(shape.agreed_with, locale) }}
            </p>
          </li>
        </ul>
      </section>
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
/*
 * Structure from a hairline and a change of surface; shadow only where something floats. The
 * lead region is two columns on a desktop and stacks on a phone, with the figure first in both,
 * because the figure is the answer and the scope is the footnote.
 */

.tax-lead {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 20px;
}

@media (min-width: 820px) {
    .tax-lead {
        grid-template-columns: minmax(0, 26rem) minmax(0, 1fr);
        align-items: start;
    }
}

.tax-lead__label {
    color: var(--text-muted);
    font-size: 13.5px;
    font-weight: 600;
    margin: 0 0 4px;
}

.tax-lead__value {
    /*
     * The largest type on the page, and tabular so the digits do not shift width when the period
     * changes. `MoneyText` isolates the figure itself; this line keeps the page's direction, so in
     * Arabic the figure stands under its own label.
     */
    font-size: clamp(1.75rem, 4vw, 2.5rem);
    font-weight: 700;
    line-height: 1.15;
    margin: 0;
    color: var(--text);
    font-variant-numeric: tabular-nums;
}

.tax-lead__value--unknown {
    color: var(--text-muted);
    font-size: clamp(1.5rem, 3.5vw, 2.25rem);
}

.tax-lead__reason,
.tax-lead__note {
    color: var(--text-muted);
    font-size: 13px;
    line-height: 1.7;
    margin: 10px 0 0;
}

.tax-lead__scope {
    border-inline-start: 1px solid var(--border);
    padding-inline-start: 20px;
}

.tax-lead__period {
    font-size: 15px;
    font-weight: 600;
    color: var(--text);
    margin: 0 0 8px;
}

.tax-lead__lines {
    margin: 0;
    padding-inline-start: 18px;
    color: var(--text-muted);
    font-size: 13px;
    line-height: 1.9;
}

.tax-group {
    margin-block-start: 28px;
}

.tax-group__heading {
    font-size: 15px;
    font-weight: 600;
    color: var(--text);
    margin: 0 0 4px;
}

.tax-group__note {
    color: var(--text-muted);
    font-size: 13px;
    line-height: 1.7;
    margin: 0 0 12px;
}

.tax-group__why {
    display: grid;
    gap: 2px;
    margin: 10px 0 0;
    color: var(--text-muted);
    font-size: 13px;
    line-height: 1.7;
}

@media (min-width: 720px) {
    .tax-group__why {
        grid-template-columns: minmax(0, 12rem) minmax(0, 1fr);
        gap: 16px;
        align-items: baseline;
    }
}

.tax-group__why-label {
    font-weight: 600;
    color: var(--text);
}

.tax-tiles {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(13rem, 1fr));
    gap: 12px;
}

.tax-tiles--coverage {
    margin-block-start: 12px;
}

.tax-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13.5px;
}

.tax-table th,
.tax-table td {
    padding: 8px 10px;
    border-block-end: 1px solid var(--border);
    text-align: start;
}

.tax-table th {
    color: var(--text-muted);
    font-weight: 600;
}

.tax-table__num {
    text-align: end;
    font-variant-numeric: tabular-nums;
}

.tax-table__key {
    font-family: var(--font-mono, ui-monospace, monospace);
    font-size: 12.5px;
}

.tax-shapes {
    list-style: none;
    margin: 0;
    padding: 0;
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
    overflow: hidden;
}

.tax-shapes__row {
    padding: 12px 14px;
    border-block-start: 1px solid var(--border);
}

.tax-shapes__row:first-child {
    border-block-start: 0;
}

.tax-shapes__head {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 12px;
}

/*
 * State is a word plus a shape, never colour alone: someone colour-blind, or reading a printed
 * export, has to get the same information.
 */
.tax-shapes__state {
    font-size: 12.5px;
    font-weight: 600;
    padding: 2px 8px;
    border: 1px solid var(--border);
    border-radius: var(--radius-sm);
    color: var(--text-muted);
}

.tax-shapes__state--decided {
    color: var(--text);
    border-color: var(--text-muted);
}

.tax-shapes__rule {
    display: inline-flex;
    gap: 8px;
    align-items: baseline;
}

.tax-shapes__base {
    margin-inline-start: auto;
    font-variant-numeric: tabular-nums;
    font-weight: 600;
}

.tax-shapes__lines {
    color: var(--text-muted);
    font-size: 12.5px;
}

.tax-shapes__attrs {
    display: grid;
    grid-template-columns: minmax(0, auto) minmax(0, 1fr);
    gap: 2px 12px;
    margin: 8px 0 0;
    font-size: 13px;
}

.tax-shapes__attrs dt {
    color: var(--text-muted);
}

.tax-shapes__attrs dd {
    margin: 0;
    color: var(--text);
}

.tax-shapes__why {
    color: var(--text-muted);
    font-size: 13px;
    line-height: 1.7;
    margin: 8px 0 0;
}
</style>

<script setup>
/*
 * What one legal entity's books recorded as sales tax in a filing period, and what the approved
 * rules say it should have been — V4 §§10 and 12.
 *
 * The two are never one group of figures. The first is a record and the second is this platform's
 * arithmetic, and a reader who took one for the other would copy an estimate onto a return.
 *
 * An entry of a company's own books says nothing of tax. There both are one reason and no table of
 * empty places, with the two pages where the amounts are put in from its papers.
 */
import { computed } from 'vue';
import BooksAndRules from '../../components/legal/tax/BooksAndRules.vue';
import ContestedRules from '../../components/legal/ContestedRules.vue';
import CreditsTaken from '../../components/legal/tax/CreditsTaken.vue';
import DataTable from '../../components/DataTable.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import Hundred from '../../components/marks/Hundred.vue';
import FigureText from '../../components/ui/FigureText.vue';
import FigureValue from '../../components/FigureValue.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NoteLine from '../../components/ui/NoteLine.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import RatesInForce from '../../components/legal/tax/RatesInForce.vue';
import ResourceState from '../../components/ResourceState.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import StateBlock from '../../components/StateBlock.vue';
import StatusChip from '../../components/StatusChip.vue';
import Strip from '../../components/layout/Strip.vue';
import Tile from '../../components/layout/Tile.vue';
import SalesTaxedAbroad from '../../components/legal/tax/SalesTaxedAbroad.vue';
import TaxAbroad from '../../components/legal/tax/TaxAbroad.vue';
import TaxPositionTabs from '../../components/legal/tax/TaxPositionTabs.vue';
import TaxReports from '../../components/legal/tax/TaxReports.vue';
import WhatIsMissing from '../../components/legal/tax/WhatIsMissing.vue';
import { legal as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { useAuthStore } from '../../stores/auth.js';
import { useEntityResource, useFilingPeriod, useLegalEntity } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { inLocale } from '../../lib/bilingual.js';
import { countryName } from '../../lib/countries.js';
import { formatDate, formatDateRange, formatList, formatNumber } from '../../lib/format.js';
import { filingPeriodLabel } from '../../lib/filingPeriods.js';
import { figureNotes } from '../../lib/figureNotes.js';
import { isNotOnOdoo } from '../../lib/legalEntities.js';
import { isAvailable, unavailableText } from '../../lib/metric.js';
import { decimalSign, decimalsOf, formatPercent } from '../../lib/money.js';

const { t, tn, locale } = useI18n();
const isFromOutside = useAuthStore().isFromOutside;
const { period } = useFilingPeriod();
const { entity } = useLegalEntity();
const saysTax = computed(() => !isNotOnOdoo(entity.value));

const position = useEntityResource(
    (entity, signal) => api.taxPosition(entity, { from: period.value.from, to: period.value.to }, signal),
    () => period.value.key,
);

const payload = computed(() => position.data.value?.data ?? {});
const meta = computed(() => position.data.value?.meta ?? {});
const basis = computed(() => payload.value.basis ?? {});

const count = (value) => formatNumber(value ?? 0, { locale: locale.value });
const percent = (rate) => formatPercent(rate, { locale: locale.value, decimals: decimalsOf(rate, 0) });
const inThisLanguage = (english, arabic) => (locale.value === 'ar' ? (arabic ?? english) : english);
const figure = (key) => payload.value.figures?.[key] ?? null;
const named = (rows) => rows.map(([key, label]) => ({ key, label: t(`legal.tax.${label}`), metric: figure(key) }));

/* ── What leads ───────────────────────────────────────────────────────────────────────── */

/** What the books come to leads. Where they recorded no tax at all, the rules' figure does, as the estimate it is. */
const byTheRules = computed(() => !(isAvailable(figure('tax_net')) && decimalSign(figure('tax_net').value) !== 0) && isAvailable(figure('tax_estimated')));
const leads = computed(() => named([byTheRules.value ? ['tax_estimated', 'estimated'] : ['tax_net', 'netLabel']])[0]);
const twice = computed(() => [
    { key: 'books', name: `${t('legal.taxWork.compare.recorded')}، ${t('legal.tax.collected')}`, metric: figure('tax_collected') },
    { key: 'rules', name: t('legal.taxWork.compare.modelled'), metric: figure('tax_estimated'), open: true },
].map((row) => (locale.value === 'ar' ? row : { ...row, name: row.name.replace('،', ',') })));
const gap = computed(() => named([['estimate_difference', 'difference']])[0]);

const recorded = computed(() => named([...(byTheRules.value ? [['tax_net', 'netLabel']] : []), ['tax_collected', 'collected'], ['tax_paid', 'paid'], ['taxable_base', 'taxableBase']]));

/* ── What of the sales has a rate ──────────────────────────────────────────────────────── */

const has = (key) => isAvailable(figure(key)) && decimalSign(figure(key).value) !== 0;
const rated = computed(() => named([
    ['base_at_a_decided_rate', 'baseDecided'],
    ...(has('base_relieved') ? [['base_relieved', 'baseRelieved']] : []),
    ['base_without_a_decided_rate', 'baseUndecided'],
]));
/** Of every hundred of them, those whose tax a rule has settled. */
const settledOf = computed(() => {
    const sizes = rated.value.map(({ metric }) => (isAvailable(metric) ? Math.abs(Number(metric.value)) : 0));
    const whole = sizes.reduce((sum, size) => sum + size, 0);

    return whole > 0 ? ((whole - sizes.at(-1)) / whole) * 100 : null;
});
/** What the estimates rest on, and why a figure is missing. The figure that leads says its own. */
const figuresSay = computed(() => figureNotes([...named([['tax_estimated', 'estimated'], ['estimate_difference', 'difference']]), ...recorded.value, ...rated.value], { t, locale: locale.value, basis: true }).map(({ text, labels }) => `${formatList(labels, locale.value)}: ${text}`));

/** The same figures in the reader's own currency, where the law works the tax out in another. */
const NAMES = { tax_collected: 'collected', tax_paid: 'paid', tax_net: 'netLabel', tax_estimated: 'estimated', estimate_difference: 'difference' };
const inYours = computed(() => {
    const shown = payload.value.in_your_currency;

    return shown && {
        ...shown,
        figures: Object.entries(NAMES).filter(([key]) => shown.figures[key]).map(([key, label]) => ({ key, label: t(`legal.tax.${label}`), metric: shown.figures[key] })),
    };
});

/** Over how much of the business the figures were worked out. */
const scope = computed(() => {
    const { companies_counted: counted, companies_excluded_unverified: excluded, sale_shapes: shapes } = basis.value;
    const unvalued = basis.value.sale_shapes_decided_without_a_value;

    return [
        tn('legal.frame.companiesCounted', counted ?? 0),
        excluded > 0 && tn('legal.frame.companiesExcluded', excluded),
        shapes > 0 && t('legal.tax.shapesCovered', { covered: count(basis.value.sale_shapes_decided), total: count(shapes) }),
        unvalued > 0 && tn('legal.tax.shapesWithoutValue', unvalued),
        payload.value.currency !== payload.value.books_currency && t('legal.tax.workedIn', { law: payload.value.currency, books: payload.value.books_currency }),
    ].filter(Boolean).map(isolateFigures);
});

/** What else is missing. Why there is no net tax stands under the figure the page leads with, and is not said again. */
const missing = computed(() => (payload.value.missing_data ?? []).filter(({ detail }) => detail === null || detail !== figure('tax_net')?.detail));

/* ── The rates ─────────────────────────────────────────────────────────────────────────── */

const rates = computed(() => basis.value.rates_in_force ?? []);

const rateChanged = computed(() => {
    const dates = (basis.value.rate_changed_on ?? []).map((date) => formatDate(date, locale.value));

    return dates.length > 0 && t('legal.tax.rateChanged', { dates: formatList(dates, locale.value) });
});

const attributesRead = computed(() => {
    const read = (basis.value.sale_attributes_read ?? []).map((key) => t(`legal.tax.attribute.${key}`));

    return read.length > 0 && t('legal.tax.attributesRead', { list: formatList(read, locale.value) });
});

/* ── The kinds of sale ─────────────────────────────────────────────────────────────────── */

const TONES = { decided: 'neutral', relieved: 'neutral', no_rule_applies: 'warning', several_rates_apply: 'warning', not_settled: 'warning' };

const classification = computed(() => payload.value.classification ?? {});
const shapes = computed(() => (classification.value.shapes ?? []).map((shape, index) => ({ ...shape, id: index })));

const shapeColumns = computed(() => [
    { key: 'kind', label: t('legal.tax.kindOfSale'), primary: true, prose: true },
    { key: 'state', label: t('legal.tax.rate') },
    { key: 'base', label: t('legal.tax.sales'), numeric: true },
    { key: 'lines', label: t('legal.tax.lines'), numeric: true },
]);

function valueOf(key, value) {
    if (value === null || value === '') return t('legal.tax.attributeMissing');
    if (typeof value === 'boolean') return t(value ? 'legal.crossBorder.yes' : 'legal.crossBorder.no');

    return key.endsWith('_country') ? countryName(String(value), locale.value) : String(value);
}

function attributesOf(shape) {
    return Object.entries(shape.attributes ?? {}).map(([key, value]) => ({
        key,
        label: t(`legal.tax.attribute.${key}`),
        value: valueOf(key, value),
    }));
}

function remarksOn(shape) {
    return [
        rateChanged.value && isolateFigures(formatDateRange(shape.from, shape.to, locale.value)),
        shape.relief && t(`legal.tax.treatment.${shape.relief.treatment ?? 'unsaid'}`, { title: inLocale(shape.relief, 'title', locale.value) }),
        inThisLanguage(shape.reason, shape.reason_ar),
        !isAvailable(shape.base) && unavailableText(shape.base, t, locale.value),
        shape.kind_not_said > 0 && tn('legal.tax.linesOfNoKind', shape.kind_not_said, { n: count(shape.kind_not_said) }),
        shape.agreed_with?.length > 0 && t('legal.tax.agreedWith', { rules: formatList(shape.agreed_with, locale.value) }),
    ].filter(Boolean);
}
</script>

<template>
  <LegalPage :title="t('legal.tax.title')" :subtitle="t('legal.tax.subtitle')" entity period>
    <TaxPositionTabs />
    <ResourceState :resource="position">
      <LeadArea
        v-if="saysTax" form="step" :label="leads.label" :period="filingPeriodLabel(period, t)" :metric="leads.metric" :finding="scope.map((line) => line.replace(/[^.]$/u, '$&.')).join(' ')"
      >
        <BooksAndRules :rows="twice" :gap="gap" />
        <template #beside="{ grips }">
          <WhatIsMissing :missing="missing" :grips="grips" />
        </template>
        <template #others>
          <Tile :title="t('legal.tax.salesBase')" hue="sky">
            <p class="figure big"><FigureText :metric="figure('sales_base')" /></p>
            <Hundred v-if="settledOf !== null" class="settled-of" :value="settledOf" :across="25" :label="t('legal.tax.baseDecided')" />
            <dl class="lines"><div v-for="part in rated" :key="part.key"><dt>{{ part.label }}</dt><dd><FigureText :metric="part.metric" /></dd></div></dl>
          </Tile>
          <Tile :title="t('legal.tax.whatWasRecorded')">
            <dl class="lines lines--first"><div v-for="one in recorded" :key="one.key"><dt>{{ one.label }}</dt><dd><FigureText :metric="one.metric" /></dd></div></dl>
          </Tile>
        </template>
      </LeadArea>
      <LeadArea v-else :label="t('legal.tax.netLabel')" :period="filingPeriodLabel(period, t)" :metric="figure('tax_net')">
        <p class="typed">{{ t('legal.tax.own.body') }}</p>
        <p class="typed typed--ways">
          <OpenableLink :to="{ name: 'legal.filings' }">{{ t('legal.tax.own.returns') }}</OpenableLink>
          <OpenableLink :to="{ name: 'legal.taxLedger' }">{{ t('legal.taxWork.openLedger') }}</OpenableLink>
        </p>
        <template v-if="missing.length > 0" #beside><WhatIsMissing :missing="missing" /></template>
      </LeadArea>
      <NoteLine v-if="saysTax" marked :notes="figuresSay" />

      <ContestedRules :rules="basis.rules_ambiguous" />
      <Strip v-if="inYours" :label="t('legal.tax.inYours.title', { currency: inYours.currency })" :items="inYours.figures" />
      <NoteLine v-if="inYours" :notes="[`${t('legal.tax.inYours.title', { currency: inYours.currency })}. ${t('legal.tax.inYours.body', { on: formatDate(inYours.on, locale) })}`]" />

      <Sheet>
        <SheetPart v-if="saysTax" :title="t('legal.tax.shapes')" flush>
          <StateBlock
            v-if="classification.state === 'not_permitted'"
            state="forbidden"
            :body="inThisLanguage(classification.reason, classification.reason_ar)"
          />
          <StateBlock v-else-if="shapes.length === 0" state="empty" :body="t('legal.tax.noShapes')" :retryable="false" />
          <DataTable v-else :columns="shapeColumns" :rows="shapes">
            <template #cell-kind="{ row }">
              <span v-if="attributesOf(row).length === 0">{{ t('legal.tax.everySale') }}</span>
              <dl v-else class="kind">
                <template v-for="pair in attributesOf(row)" :key="pair.key">
                  <dt>{{ pair.label }}</dt>
                  <dd><bdi>{{ pair.value }}</bdi></dd>
                </template>
              </dl>
              <p v-for="remark in remarksOn(row)" :key="remark" class="kind__remark">{{ remark }}</p>
            </template>
            <template #cell-state="{ row }">
              <span class="settled">
                <span v-if="row.rate !== null" class="num settled__rate">{{ percent(row.rate) }}</span>
                <StatusChip v-if="row.state !== 'decided'" :tone="TONES[row.state]" :label="t(`legal.tax.state.${row.state}`)" />
              </span>
            </template>
            <template #cell-base="{ value }"><FigureValue :metric="value" /></template>
            <template #cell-lines="{ value }">{{ count(value) }}</template>
          </DataTable>
        </SheetPart>
        <CreditsTaken v-if="saysTax" :held="payload.credits" />
        <SheetPart v-if="!saysTax" :title="t('legal.tax.ratesInForce')" :note="rateChanged || null">
          <StateBlock v-if="rates.length === 0" state="empty" :body="t('legal.tax.noRates')" :retryable="false" />
          <RatesInForce v-else :rates="rates" />
        </SheetPart>
        <template v-if="saysTax" #margin>
          <h3 class="margin">{{ t('legal.tax.ratesInForce') }}</h3>
          <NoteLine v-if="rateChanged" :notes="[rateChanged]" />
          <p v-if="rates.length === 0">{{ t('legal.tax.noRates') }}</p>
          <RatesInForce v-else :rates="rates" />
        </template>
      </Sheet>

      <div class="abroad">
        <SalesTaxedAbroad v-if="payload.sales_under_another_tax?.rows.length > 0" :rows="payload.sales_under_another_tax.rows" />
        <TaxAbroad v-if="payload.registered_abroad?.length > 0" />
      </div>

      <!-- They are run in the report centre, which an adviser is not let into. -->
      <TaxReports v-if="!isFromOutside" />

      <ExplainNotes v-if="saysTax" :notes="[meta.recorded_note, meta.base_note, meta.estimate_note, attributesRead]" />
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
.figure { margin: 0; font-size: var(--figure-middle); }
.settled-of { margin-block: var(--space-3); }
.lines { display: grid; gap: var(--space-2); margin: auto 0 0; font-size: var(--type-1); }
.lines > div { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 var(--space-3); }
.lines dt { color: var(--text-2); }
.lines dd { margin: 0; font-weight: var(--weight-name); color: var(--text); }
.lines--first { margin-block: 0; }
.lines--first > div:first-child { display: grid; justify-content: stretch; }
.lines--first > div:first-child dd { font-size: var(--figure-middle); font-weight: var(--weight-lead); }
.typed { margin: var(--space-2) 0 0; max-width: 44rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text); }
.typed--ways { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); font-weight: var(--weight-word); }
.typed--ways a { color: var(--text); }
.margin { margin: 0 0 var(--space-3); font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); }
.abroad { display: grid; gap: var(--frame-gap); min-width: 0; }
.abroad > * { grid-column: auto; }
@media (min-width: 1100px) { .abroad { grid-template-columns: repeat(auto-fit, minmax(420px, 1fr)); } }
.abroad:not(:has(*)) { display: none; }
.kind { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: var(--space-1) var(--space-3); margin: 0; }
.kind dt { color: var(--text-3); font-weight: var(--weight-word); }
.kind dd { margin: 0; }
.kind__remark { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); font-weight: var(--weight-text); color: var(--text-2); }
.settled { display: inline-flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
.settled__rate { font-size: var(--type-3); font-weight: var(--weight-figure); }
</style>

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
import ContestedRules from '../../components/legal/ContestedRules.vue';
import DataTable from '../../components/DataTable.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FigureStrip from '../../components/FigureStrip.vue';
import FigureValue from '../../components/FigureValue.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import MissingData from '../../components/legal/tax/MissingData.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import PageSection from '../../components/PageSection.vue';
import RatesTable from '../../components/legal/RatesTable.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import StatusChip from '../../components/StatusChip.vue';
import CreditsTaken from '../../components/legal/tax/CreditsTaken.vue';
import SalesTaxedAbroad from '../../components/legal/tax/SalesTaxedAbroad.vue';
import TaxAbroad from '../../components/legal/tax/TaxAbroad.vue';
import TaxPositionTabs from '../../components/legal/tax/TaxPositionTabs.vue';
import TaxReports from '../../components/legal/tax/TaxReports.vue';
import { legal as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { useAuthStore } from '../../stores/auth.js';
import { useEntityResource, useFilingPeriod, useLegalEntity } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { inLocale } from '../../lib/bilingual.js';
import { countryName } from '../../lib/countries.js';
import { formatDate, formatDateRange, formatList, formatNumber } from '../../lib/format.js';
import { filingPeriodLabel } from '../../lib/filingPeriods.js';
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
const strip = (rows) => rows.map(([key, label]) => ({ key, label: t(`legal.tax.${label}`), metric: payload.value.figures?.[key] ?? null }));

const recorded = computed(() => strip([
    ['tax_collected', 'collected'],
    ['tax_paid', 'paid'],
    ['taxable_base', 'taxableBase'],
    ['sales_base', 'salesBase'],
]));

const has = (key) => isAvailable(payload.value.figures?.[key]) && decimalSign(payload.value.figures[key].value) !== 0;
const modelled = computed(() => strip([
    ['tax_estimated', 'estimated'],
    ['estimate_difference', 'difference'],
    ['base_at_a_decided_rate', 'baseDecided'],
    ...(has('base_relieved') ? [['base_relieved', 'baseRelieved']] : []),
    ['base_without_a_decided_rate', 'baseUndecided'],
]));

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
const missing = computed(() => (payload.value.missing_data ?? []).filter(({ detail }) => detail === null || detail !== payload.value.figures?.tax_net?.detail));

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
      <LeadFigure :label="t('legal.tax.netLabel')" :metric="payload.figures?.tax_net">
        <template v-if="!saysTax" #answer>
          <p class="typed">{{ t('legal.tax.own.body') }}</p>
          <p class="typed typed--ways">
            <OpenableLink :to="{ name: 'legal.filings' }">{{ t('legal.tax.own.returns') }}</OpenableLink>
            <OpenableLink :to="{ name: 'legal.taxLedger' }">{{ t('legal.taxWork.openLedger') }}</OpenableLink>
          </p>
        </template>
        <p class="scope__period">{{ filingPeriodLabel(period, t) }}</p>
        <ul v-if="saysTax" class="scope__lines figures">
          <li v-for="line in scope" :key="line">{{ line }}</li>
        </ul>
      </LeadFigure>

      <ContestedRules :rules="basis.rules_ambiguous" />

      <template v-if="saysTax">
        <PageSection :title="t('legal.tax.whatWasRecorded')"><FigureStrip :figures="recorded" /></PageSection>
        <PageSection :title="t('legal.tax.whatARuleSays')"><FigureStrip :figures="modelled" basis /></PageSection>
        <CreditsTaken :held="payload.credits" />
      </template>

      <PageSection v-if="inYours" :title="t('legal.tax.inYours.title', { currency: inYours.currency })" :subtitle="t('legal.tax.inYours.body', { on: formatDate(inYours.on, locale) })"><FigureStrip :figures="inYours.figures" /></PageSection>
      <MissingData :missing="missing" />

      <PageSection :title="t('legal.tax.ratesInForce')" :subtitle="rateChanged || null" framed>
        <StateBlock v-if="rates.length === 0" state="empty" :body="t('legal.tax.noRates')" :retryable="false" />
        <RatesTable v-else :rates="rates" />
      </PageSection>

      <PageSection v-if="saysTax" :title="t('legal.tax.shapes')" framed>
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
      </PageSection>

      <SalesTaxedAbroad v-if="payload.sales_under_another_tax?.rows.length > 0" :rows="payload.sales_under_another_tax.rows" />
      <TaxAbroad v-if="payload.registered_abroad?.length > 0" />

      <!-- They are run in the report centre, which an adviser is not let into. -->
      <TaxReports v-if="!isFromOutside" />

      <ExplainNotes v-if="saysTax" :notes="[meta.recorded_note, meta.base_note, meta.estimate_note, attributesRead]" />
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
.typed { margin: var(--space-2) 0 0; max-width: 44rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text); }
.typed--ways { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); font-weight: 500; }
.typed--ways a { color: var(--brand-ink); text-decoration-line: underline; }
.scope__period {
    margin: 0 0 var(--space-1);
    font-size: var(--type-2);
    font-weight: 500;
    color: var(--text);
}
.scope__lines {
    margin: 0;
    padding: 0;
    list-style: none;
}
.kind {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr);
    gap: var(--space-1) var(--space-3);
    margin: 0;
}
.kind dt { color: var(--text-muted); font-weight: 500; }
.kind dd { margin: 0; }
.kind__remark {
    margin: var(--space-1) 0 0;
    font-size: var(--type-1);
    line-height: var(--leading-body);
    font-weight: 400;
    color: var(--text-muted);
}
.settled {
    display: inline-flex;
    flex-wrap: wrap;
    align-items: center;
    gap: var(--space-2);
}
.settled__rate { font-weight: 500; }
</style>

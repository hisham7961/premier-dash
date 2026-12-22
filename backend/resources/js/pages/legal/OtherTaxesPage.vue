<script setup>
/*
 * The taxes that are not the sales tax, over one filing period: withholding, payroll, customs and
 * corporate income — V4 §10.
 *
 * Only withholding can be worked out from this platform's records, so it leads. The others are
 * named with what is missing, because a tax absent from a screen reads as a tax with nothing owed.
 */
import { computed } from 'vue';
import ContestedRules from '../../components/legal/ContestedRules.vue';
import DataTable from '../../components/DataTable.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FigureStrip from '../../components/FigureStrip.vue';
import FigureValue from '../../components/FigureValue.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import OtherTaxTabs from '../../components/legal/tax/OtherTaxTabs.vue';
import PageSection from '../../components/PageSection.vue';
import RatesTable from '../../components/legal/RatesTable.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import { isolateFigures } from '../../components/figureText.js';
import { legal as api } from '../../api/endpoints.js';
import { useEntityResource, useFilingPeriod } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { inLocale } from '../../lib/bilingual.js';
import { formatDate, formatList } from '../../lib/format.js';
import { figureNotes } from '../../lib/figureNotes.js';
import { filingPeriodLabel } from '../../lib/filingPeriods.js';
import { isAvailable, unavailableText } from '../../lib/metric.js';
import { leadRow, taxRows } from '../../lib/otherTaxes.js';

const { t, tn, locale } = useI18n();
const { period } = useFilingPeriod();

const position = useEntityResource(
    (entity, signal) => api.otherTaxes(entity, { from: period.value.from, to: period.value.to }, signal),
    () => period.value.key,
);

const payload = computed(() => position.data.value?.data ?? null);
const meta = computed(() => position.data.value?.meta ?? {});

const rows = computed(() => taxRows(payload.value));
const lead = computed(() => leadRow(rows.value));
const others = computed(() => rows.value.filter((row) => row !== lead.value));

/* A tax worked out country by country may have a figure in one of them and none for them all. */
const isWorkedOut = (row) => isAvailable(row.estimated) || row.places.some(({ estimated }) => isAvailable(estimated));
const worked = computed(() => others.value.filter(isWorkedOut));
const silent = computed(() => others.value.filter((row) => !isWorkedOut(row)));

const placeColumns = (row) => [
    { key: 'name', label: t('legal.otherTax.place'), primary: true, prose: true },
    { key: 'base', label: t('legal.otherTax.base'), numeric: true },
    { key: 'estimated', label: t('legal.otherTax.estimated'), numeric: true },
    ...(row.places.some((place) => place.after_credits) ? [{ key: 'after_credits', label: t('legal.otherTax.afterCredits'), numeric: true }] : []),
];
const placeRows = (row) => row.places.map((place) => ({
    ...place,
    id: place.jurisdiction.id,
    name: inLocale(place.jurisdiction, 'name', locale.value),
    reasons: figureNotes([place.base, place.estimated].map((metric) => ({ label: '', metric })), { t, locale: locale.value }).map(({ text }) => text),
}));
const figuresOf = (row) => [
    { key: 'base', label: t('legal.otherTax.base'), metric: row.base },
    { key: 'estimated', label: t('legal.otherTax.estimated'), metric: row.estimated },
];

const nameOf = (tax) => t(`legal.otherTax.tax.${tax}`);
const inThisLanguage = (english, arabic) => (locale.value === 'ar' ? (arabic ?? english) : english);

/** What the amounts beneath the estimate rest on or are missing, less what the estimate has said. */
const scopeNotes = computed(() => {
    const { base, estimated, excluded } = lead.value;
    const say = (...metrics) => figureNotes(metrics.filter(Boolean).map((metric) => ({ label: '', metric })), { t, locale: locale.value, basis: true })
        .map((note) => note.text);

    return say(base, excluded?.amount).filter((text) => !say(estimated).includes(text));
});

/** What the credits on the register do to the estimate, where there are any. */
const credits = computed(() => {
    const held = lead.value.credits;

    if (![held?.counted, held?.review_required, held?.excluded].some((list) => list?.length > 0)) return [];

    return [
        { key: 'applied', label: t('legal.otherTax.creditsApplied'), metric: held.credits_applied },
        { key: 'after', label: t('legal.otherTax.afterCredits'), metric: held.liability_after_credits },
        { key: 'unused', label: t('legal.otherTax.creditUnused'), metric: held.credit_unused },
    ];
});

const rateChanged = computed(() => {
    const dates = lead.value.changedOn.map((date) => formatDate(date, locale.value));

    return dates.length > 0 ? t('legal.otherTax.rateChanged', { dates: formatList(dates, locale.value) }) : null;
});

/** The taxes with no rate on record, which is another silence than having nothing to apply one to. */
const withoutRules = computed(() => formatList(
    silent.value.filter((row) => !row.missing && row.rules.length === 0 && row.contested.length === 0).map((row) => nameOf(row.tax)),
    locale.value,
));

/** Why a tax has no figure, in one sentence about that tax. */
function whyNone(row) {
    if (row.missing) return t('legal.otherTax.missing');
    if (row.base.reason === 'base_not_mirrored') return t(`legal.otherTax.chargedOn.${row.tax}`);

    return isAvailable(row.base) ? unavailableText(row.estimated, t, locale.value) : unavailableText(row.base, t, locale.value);
}
</script>

<template>
  <LegalPage :title="t('legal.otherTax.title')" :subtitle="t('legal.otherTax.subtitle')" entity period>
    <OtherTaxTabs />
    <ResourceState :resource="position">
      <LeadFigure :label="nameOf(lead.tax)" :metric="lead.estimated">
        <p class="scope__period">{{ filingPeriodLabel(period, t) }}</p>
        <p class="scope__base">{{ t('legal.otherTax.base') }} <FigureValue :metric="lead.base" /></p>
        <template v-if="lead.excluded">
          <p class="scope__base">{{ tn('legal.otherTax.excludedDocuments', lead.excluded.documents) }} <FigureValue :metric="lead.excluded.amount" /></p>
          <p class="scope__line">{{ inThisLanguage(lead.excluded.reason, lead.excluded.reasonAr) }}</p>
        </template>
        <p v-for="note in scopeNotes" :key="note" class="scope__line">{{ note }}</p>
      </LeadFigure>

      <ContestedRules :rules="lead.contested" />

      <PageSection v-if="credits.length > 0" :title="t('legal.otherTax.credits')"><FigureStrip :figures="credits" basis /></PageSection>

      <PageSection :title="t('legal.tax.ratesInForce')" :subtitle="rateChanged" framed>
        <StateBlock v-if="lead.rules.length === 0" state="empty" :body="t('legal.otherTax.noRules')" :retryable="false" />
        <RatesTable v-else :rates="lead.rules" />
      </PageSection>

      <PageSection v-for="row in worked" :key="row.tax" :title="nameOf(row.tax)" :subtitle="row.places.length > 1 ? t('legal.otherTax.onlyByPlace') : null" :framed="row.places.length > 0">
        <DataTable v-if="row.places.length > 0" class="places" :columns="placeColumns(row)" :rows="placeRows(row)">
          <template #cell-name="{ row: place }">
            {{ place.name }}
            <p v-for="why in place.reasons" :key="why" class="other__why">{{ isolateFigures(why) }}</p>
          </template>
          <template v-for="key in ['base', 'estimated', 'after_credits']" :key="key" #[`cell-${key}`]="{ value }"><FigureValue :metric="value" /></template>
        </DataTable>
        <FigureStrip v-else :figures="figuresOf(row)" basis />
        <ContestedRules :rules="row.contested" />
        <RatesTable v-if="row.rules.length > 0" class="other__rates" :rates="row.rules" />
        <p v-for="one in row.waiting" :key="one.key" class="places__left">{{ isolateFigures(inThisLanguage(one.text, one.text_ar)) }} <router-link :to="{ name: 'legal.supply-kinds' }">{{ t('legal.otherTax.classify') }}</router-link></p>
      </PageSection>

      <PageSection v-if="silent.length > 0" :title="t('legal.otherTax.others')" :subtitle="t('legal.otherTax.othersNote')">
        <ul class="others">
          <li v-for="row in silent" :key="row.tax" class="other">
            <div class="other__head"><h3 class="other__name">{{ nameOf(row.tax) }}</h3></div>
            <p class="other__why">{{ isolateFigures(whyNone(row)) }}</p>
            <p v-if="row.waiting.length > 0" class="other__why"><router-link :to="{ name: 'legal.supply-kinds' }">{{ t('legal.otherTax.classify') }}</router-link></p>
            <ContestedRules :rules="row.contested" />
            <RatesTable v-if="row.rules.length > 0" class="other__rates" :rates="row.rules" />
          </li>
        </ul>
        <p v-if="withoutRules" class="elsewhere">{{ t('legal.otherTax.noRulesFor', { taxes: withoutRules }) }}</p>
      </PageSection>

      <p v-if="payload?.sales_tax_is_elsewhere" class="elsewhere">
        {{ inThisLanguage(payload.sales_tax_is_elsewhere.note, payload.sales_tax_is_elsewhere.note_ar) }}
        <router-link :to="{ name: 'legal.taxPosition' }">{{ t('legal.otherTax.openSalesTax') }}</router-link>
      </p>
      <p class="elsewhere"><router-link :to="{ name: 'legal.taxLedger' }">{{ t('legal.otherTax.openLedger') }}</router-link></p>

      <ExplainNotes :notes="[meta.withholding_note, meta.estimate_note, meta.unmeasured_note]" />
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
.scope__period {
    margin: 0 0 4px;
    font-size: 15px;
    font-weight: 600;
    color: var(--text);
}
.scope__line { margin: 0 0 6px; }
.scope__base {
    margin: 0 0 4px;
    font-weight: 600;
    color: var(--text);
}
.others {
    margin: 0;
    padding: 0;
    list-style: none;
    overflow: hidden;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
}
.other { padding: 14px 16px; }
.other + .other { border-block-start: 1px solid var(--border); }
.other__head {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    justify-content: space-between;
    gap: 4px 16px;
}
.other__name {
    margin: 0;
    font-size: 14.5px;
    line-height: 22px;
    font-weight: 600;
    color: var(--text);
}
.other__why {
    margin: 2px 0 0;
    max-width: 46rem;
    font-size: 13.5px;
    line-height: 1.7;
    color: var(--text-muted);
}
.other__rates { margin-block-start: 10px; }
.elsewhere {
    margin: 0;
    font-size: 13.5px;
    line-height: 1.7;
    color: var(--text-muted);
}
.elsewhere a, .other__why a, .places__left a { font-weight: 600; color: var(--brand-ink); }
.places :deep(td) { vertical-align: top; }
.places__left { margin: 8px 0 0; max-width: 46rem; font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
.others + .elsewhere { margin-block-start: 10px; }
</style>

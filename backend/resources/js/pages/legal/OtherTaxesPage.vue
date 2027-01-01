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
import CreditsTaken from '../../components/legal/tax/CreditsTaken.vue';
import DataTable from '../../components/DataTable.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FigureLines from '../../components/legal/tax/FigureLines.vue';
import FigureText from '../../components/ui/FigureText.vue';
import FigureValue from '../../components/FigureValue.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NoteLine from '../../components/ui/NoteLine.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import OtherTaxTabs from '../../components/legal/tax/OtherTaxTabs.vue';
import RateOfBase from '../../components/legal/tax/RateOfBase.vue';
import RatesInForce from '../../components/legal/tax/RatesInForce.vue';
import ResourceState from '../../components/ResourceState.vue';
import Tile from '../../components/layout/Tile.vue';
import { isolateFigures } from '../../components/figureText.js';
import { legal as api } from '../../api/endpoints.js';
import { useEntityResource, useFilingPeriod } from '../../composables/useLegalScope.js';
import { onSignal } from '../../lib/signal.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { inLocale } from '../../lib/bilingual.js';
import { formatDate, formatList } from '../../lib/format.js';
import { figureNotes } from '../../lib/figureNotes.js';
import { filingPeriodLabel } from '../../lib/filingPeriods.js';
import { isAvailable, unavailableText } from '../../lib/metric.js';
import { leadRow, taxRows } from '../../lib/otherTaxes.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
/** Where kinds of supply are answered for, for a reader who can open it. */
const opens = useOpenable();
const classifying = opens({ name: 'legal.supply-kinds' });
const ledger = opens({ name: 'legal.taxLedger' });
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

/** What the figures rest on, and why one is missing that the lead does not say of itself. */
const scopeNotes = computed(() => {
    const { base, estimated, excluded } = lead.value;
    const say = (...metrics) => figureNotes(metrics.filter(Boolean).map((metric) => ({ label: '', metric })), { t, locale: locale.value, basis: true })
        .map((note) => note.text);

    return isAvailable(estimated) ? say(estimated, base, excluded?.amount) : say(base, excluded?.amount).filter((text) => !say(estimated).includes(text));
});

const rateChanged = computed(() => {
    const dates = lead.value.changedOn.map((date) => formatDate(date, locale.value));

    return dates.length > 0 ? t('legal.otherTax.rateChanged', { dates: formatList(dates, locale.value) }) : null;
});

/** One rate over all of the base is drawn. Several, or one that holds for a part of it, are only listed. */
const only = computed(() => {
    const { base, estimated, rules } = lead.value;

    return isAvailable(base) && isAvailable(estimated) && rules.length === 1 && !rules[0].charged_on && rules[0].applies !== 'by_payment' ? rules[0] : null;
});

/** What somebody here can say, and until then a figure waits for it. */
const waiting = computed(() => rows.value.flatMap((row) => row.waiting.map((one) => ({ key: `${row.tax} ${one.key}`, tax: nameOf(row.tax), text: inThisLanguage(one.text, one.text_ar) }))));

/** Each then says of which tax it is. */
const severalWait = computed(() => new Set(waiting.value.map(({ tax }) => tax)).size > 1);

/** One that waits for the reader stands on the signal already, and is not listed again where there is nothing more to say of it. */
const listed = computed(() => silent.value.filter((row) => lead.value.excluded || row.waiting.length === 0 || row.rules.length > 0 || row.contested.length > 0));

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
      <LeadArea form="step" :label="nameOf(lead.tax)" :period="filingPeriodLabel(period, t)" :metric="lead.estimated">
        <RateOfBase v-if="only" :rate="only.rate" :name="t('legal.otherTax.base')" :base="lead.base" />
        <p v-else class="base">{{ t('legal.otherTax.base') }} <b><FigureText :metric="lead.base" /></b></p>
        <template #beside="{ grips }">
          <Tile v-if="lead.excluded" v-bind="onSignal(auth.can('tax.prepare_calculations'))" :title="t('legal.otherTax.leftOut')" :grips="grips">
            <p class="figure"><FigureText :metric="lead.excluded.amount" /></p>
            <p class="said">{{ tn('legal.otherTax.excludedDocuments', lead.excluded.documents) }}</p>
            <p class="said">{{ inThisLanguage(lead.excluded.reason, lead.excluded.reasonAr) }}</p>
          </Tile>
          <Tile v-else-if="waiting.length > 0" v-bind="onSignal(auth.can('tax.prepare_calculations'))" :title="severalWait ? t('legal.folder.waits') : waiting[0].tax" :grips="grips">
            <p v-for="one in waiting" :key="one.key" class="asks"><template v-if="severalWait">{{ one.tax }}{{ ': ' }}</template>{{ isolateFigures(one.text) }}</p>
            <p v-if="classifying" class="way"><router-link :to="classifying">{{ t('legal.otherTax.classify') }}</router-link></p>
          </Tile>
          <Tile v-else :title="t('legal.otherTax.tax.sales_tax')" hue="graphite" :grips="grips">
            <p v-if="payload?.sales_tax_is_elsewhere" class="said">{{ inThisLanguage(payload.sales_tax_is_elsewhere.note, payload.sales_tax_is_elsewhere.note_ar) }}</p>
            <p class="way ways"><OpenableLink :to="{ name: 'legal.taxPosition' }">{{ t('legal.otherTax.openSalesTax') }}</OpenableLink><router-link v-if="ledger" :to="ledger">{{ t('legal.otherTax.openLedger') }}</router-link></p>
          </Tile>
        </template>
        <template #others>
          <Tile :title="t('legal.tax.ratesInForce')" hue="sky">
            <p v-if="lead.rules.length === 0" class="said">{{ t('legal.otherTax.noRules') }}</p>
            <RatesInForce v-else :rates="lead.rules" />
            <p v-if="rateChanged" class="said">{{ rateChanged }}</p>
          </Tile>
        </template>
      </LeadArea>

      <NoteLine marked :notes="scopeNotes" />
      <ContestedRules :rules="lead.contested" />
      <CreditsTaken :held="lead.credits" />

      <div v-if="worked.length > 0" class="taxes">
        <Tile v-for="row in worked" :key="row.tax" :title="nameOf(row.tax)" :wide="12">
          <NoteLine v-if="row.places.length > 1" :notes="[t('legal.otherTax.onlyByPlace')]" />
          <DataTable v-if="row.places.length > 0" class="places" :columns="placeColumns(row)" :rows="placeRows(row)">
            <template #cell-name="{ row: place }">
              {{ place.name }}
              <p v-for="why in place.reasons" :key="why" class="why">{{ isolateFigures(why) }}</p>
            </template>
            <template v-for="key in ['base', 'estimated', 'after_credits']" :key="key" #[`cell-${key}`]="{ value }"><FigureValue :metric="value" /></template>
          </DataTable>
          <FigureLines v-else :figures="figuresOf(row).toReversed()" basis />
          <ContestedRules :rules="row.contested" />
          <RatesInForce v-if="row.rules.length > 0" class="rates" :rates="row.rules" />
          <p v-for="one in row.waiting" :key="one.key" class="why">{{ isolateFigures(inThisLanguage(one.text, one.text_ar)) }} <router-link v-if="classifying" :to="classifying">{{ t('legal.otherTax.classify') }}</router-link></p>
        </Tile>
      </div>
      <CreditsTaken v-for="row in worked" :key="`credits ${row.tax}`" :held="row.credits" :title="t('legal.otherTax.creditsOf', { tax: nameOf(row.tax) })" />

      <section v-if="silent.length > 0" class="silent">
        <header><h2>{{ t('legal.otherTax.others') }}</h2><NoteLine :notes="[t('legal.otherTax.othersNote')]" /></header>
        <div class="taxes">
          <Tile v-for="row in listed" :key="row.tax" :title="nameOf(row.tax)" :level="3">
            <p class="why">{{ isolateFigures(whyNone(row)) }}</p>
            <p v-if="classifying && row.waiting.length > 0" class="why"><router-link :to="classifying">{{ t('legal.otherTax.classify') }}</router-link></p>
            <ContestedRules :rules="row.contested" />
            <RatesInForce v-if="row.rules.length > 0" class="rates" :rates="row.rules" />
          </Tile>
        </div>
        <p v-if="withoutRules" class="elsewhere">{{ t('legal.otherTax.noRulesFor', { taxes: withoutRules }) }}</p>
      </section>

      <p v-if="lead.excluded || waiting.length > 0" class="elsewhere">
        <template v-if="payload?.sales_tax_is_elsewhere">
          {{ inThisLanguage(payload.sales_tax_is_elsewhere.note, payload.sales_tax_is_elsewhere.note_ar) }}
          <OpenableLink :to="{ name: 'legal.taxPosition' }">{{ t('legal.otherTax.openSalesTax') }}</OpenableLink>
        </template>
        <router-link v-if="ledger" :to="ledger">{{ t('legal.otherTax.openLedger') }}</router-link>
      </p>

      <ExplainNotes :notes="[meta.withholding_note, meta.estimate_note, meta.unmeasured_note]" />
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
.figure { margin: 0 0 var(--space-2); font-size: var(--figure-large); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.said { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.asks { margin: 0 0 var(--space-3); font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.base { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 var(--space-4); margin: 0; font-size: var(--type-2); color: var(--text-2); }
.base b { color: var(--text); }
.ways { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); }
.way { margin: auto 0 0; font-size: var(--type-1); font-weight: var(--weight-name); }
.way a { color: inherit; }
.silent { display: grid; gap: var(--space-3); margin-block-start: var(--space-3); }
.silent > header { display: grid; gap: var(--space-1); }
.silent h2 { margin: 0; font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); }
.taxes { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 300px), 1fr)); gap: var(--frame-gap); }
.taxes > :deep(*) { grid-column: auto; }
.why { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.rates { margin-block-start: var(--space-5); }
.places :deep(td) { vertical-align: top; }
.elsewhere { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-3); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.elsewhere a, .why a { font-weight: var(--weight-word); color: var(--text); }
</style>

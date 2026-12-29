<script setup>
/*
 * One share, closed on its figure and open on everything it was worked out from: each input with its
 * weight, what holds it back, what nobody can tell, and the same share for each company.
 *
 * What nobody can tell is in neither half of the share. It is listed, so that it is not read as met.
 */
import { computed } from 'vue';
import CountedList from './CountedList.vue';
import DataTable from '../../DataTable.vue';
import FigureValue from '../../FigureValue.vue';
import FoldedRow from '../compliance/FoldedRow.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/legalDuty.js';
import { basisText, isEstimate } from '../../../lib/metric.js';

const props = defineProps({
    /** One of `SHARES`. */
    share: { type: Object, required: true },
    metric: { type: Object, required: true },
    companies: { type: Array, required: true },
});

const { t, tn, locale } = useI18n();
const count = (value) => formatNumber(value ?? 0, { locale: locale.value });
const meta = computed(() => props.metric.meta ?? {});

const inputs = computed(() => (meta.value.inputs ?? []).map((input) => ({
    ...input,
    label: inLocale(input, 'name', locale.value),
    about: inLocale(input, 'counts', locale.value),
    to: meta.value.pages?.[input.id] ?? null,
    result: input.of > 0 ? t('legal.tower.ofCount', { met: count(input.met), of: count(input.of) }) : t('legal.tower.nothingToCount'),
})));

/** What there is to know of it before it is opened. */
const about = computed(() => {
    const { blocking_count: held, unknown_count: untold, numerator, denominator } = meta.value;

    if (held !== undefined) return inOneLine([held > 0 && tn('legal.tower.holding', held), untold > 0 && tn('legal.tower.untold', untold)], locale.value);
    if (denominator !== undefined) return t('legal.tower.detailsRecorded', { met: count(numerator), of: count(denominator) });

    const short = inputs.value.filter(({ met, of }) => of > met).map(({ label }) => label);

    return short.length > 0 ? t('legal.tower.shortOf', { names: formatList(short, locale.value) }) : null;
});

/** What holds it back, or what nobody can tell of it, and where that is put right. */
const reasons = (rows) => (rows ?? []).map((row, at) => ({
    key: at,
    name: inLocale(row, 'about', locale.value),
    to: row.link,
    // Two companies can keep the books of one entity, and then the book says which of them it is.
    about: [inOneLine([asWritten(inLocale(row.company, 'name', locale.value) ?? ''), row.book && asWritten(row.book)], locale.value)],
}));

const lacks = computed(() => (meta.value.missing_fields ?? []).map((company) => ({
    key: company.id,
    name: inLocale(company, 'name', locale.value),
    to: company.link,
    about: [company.missing_fields.length > 0
        ? t('legal.tower.stillMissing', { names: formatList(company.missing_fields.map((field) => inLocale(field, 'name', locale.value)), locale.value) })
        : t('legal.tower.nothingMissing')],
})));

const columns = computed(() => [
    { key: 'label', label: t('legal.tower.input'), primary: true, prose: true },
    { key: 'weight', label: t('legal.tower.weight'), numeric: true },
    { key: 'result', label: t('legal.tower.result'), numeric: true, sentence: true },
    { key: 'unknown', label: t('legal.tower.notKnown'), numeric: true },
]);

const each = computed(() => (props.companies.length > 1 ? props.companies : []).filter(({ is_running: running }) => running !== false).map((company) => ({
    id: company.id,
    name: inLocale(company, 'name', locale.value),
    to: company.link,
    metric: props.share.of(company),
})));
</script>

<template>
  <FoldedRow>
    <template #what>
      {{ t(`legal.tower.${share.label}`) }}
      <span v-if="about" class="about">{{ isolateFigures(about) }}</span>
      <span class="reach marks" aria-hidden="true"><i class="mk is-along" :class="{ 'is-ahead': isEstimate(metric) }" :style="{ inlineSize: `${Math.min(100, Math.max(0, Number(metric.value ?? 0)))}%` }" /></span>
    </template>
    <template #stands><strong class="figure"><FigureValue :metric="metric" kind="percent" /></strong></template>

    <p v-if="isEstimate(metric)" class="line">{{ isolateFigures(basisText(metric, t, locale)) }}</p>

    <div v-if="inputs.length > 0" class="inputs">
      <DataTable :columns="columns" :rows="inputs">
        <template #cell-label="{ row }">
          <router-link v-if="row.to" :to="row.to" class="name">{{ row.label }}</router-link>
          <span v-else class="name">{{ row.label }}</span>
          <span class="under">{{ isolateFigures(row.about) }}</span>
        </template>
        <template #cell-weight="{ value }">{{ count(value) }}</template>
        <template #cell-result="{ value }">{{ isolateFigures(value) }}</template>
        <template #cell-unknown="{ value }">{{ count(value) }}</template>
      </DataTable>
    </div>

    <CountedList v-if="meta.blocking?.length > 0" :title="t('legal.tower.holdsBack')" :rows="reasons(meta.blocking)" :total="meta.blocking_count" />
    <CountedList v-if="meta.unknown?.length > 0" :title="t('legal.tower.cannotTell')" :rows="reasons(meta.unknown)" :total="meta.unknown_count" />
    <CountedList v-if="lacks.length > 0" :rows="lacks" :total="lacks.length" />

    <div v-if="each.length > 0">
      <h4 class="head">{{ t('legal.tower.byCompany') }}</h4>
      <dl class="each">
        <div v-for="company in each" :key="company.id" class="each__row">
          <dt><router-link :to="company.to"><bdi>{{ company.name }}</bdi></router-link></dt>
          <dd><FigureValue v-if="company.metric" :metric="company.metric" kind="percent" /><template v-else>{{ t('legal.tower.notTurnedOn') }}</template></dd>
        </div>
      </dl>
    </div>

    <p v-if="meta.how_this_was_measured" class="line">{{ isolateFigures(inLocale(meta, 'how_this_was_measured', locale)) }}</p>
  </FoldedRow>
</template>

<style scoped>
/* How far it reaches of a hundred, hatched where it is an estimate. */
.reach { display: block; block-size: 10px; margin-block-start: var(--space-2); border-radius: var(--corner-pill); background: color-mix(in srgb, var(--text) 9%, transparent); overflow: hidden; }
.reach i { --a: var(--teal-lit); --b: var(--teal-hue); --c: var(--teal-deep); display: block; block-size: 100%; border-radius: var(--corner-pill); }
.about { display: block; font-size: var(--type-1); font-weight: 400; line-height: var(--leading-body); color: var(--text-3); }
.figure { font-size: var(--type-3); font-weight: 400; color: var(--text); }
.line { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.name { color: var(--text); }
.under { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.head { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: 500; color: var(--text-2); }
.each { display: grid; gap: var(--space-2); margin: 0; max-width: 32rem; font-size: var(--type-1); }
.each__row { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 var(--space-4); }
.each dt { min-width: 0; }
.each dd { margin: 0; font-variant-numeric: tabular-nums; }
.each a { color: var(--text); }
</style>

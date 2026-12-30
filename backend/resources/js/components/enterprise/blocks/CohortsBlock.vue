<script setup>
/*
 * What became of those who began together. The shade repeats the figure in it and says nothing by itself. A step that
 * has not come yet is an empty place; one nobody measured says so.
 */
import { computed } from 'vue';
import WhyMissing from '../WhyMissing.vue';
import { isolateFigures } from '../../figureText.js';
import { formatBucket, formatNumber } from '../../../lib/format.js';
import { isAvailable, isRange } from '../../../lib/metric.js';
import { longestOf, placeOf, written } from '../../../lib/enterprise/figures.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ block: { type: Object, required: true } });
const { t, tn, locale } = useI18n();

/** The beginning is all of them, and would leave every other place pale. */
const most = computed(() => longestOf(props.block.rows.flatMap(({ values }) => values.slice(1).filter(Boolean))));
const shade = (metric, at) => {
    const place = placeOf(metric);
    if (place === null || at === 0 || most.value === 0) return 0;

    return Math.min(4, Math.ceil((Math.abs(place) / most.value) * 4));
};
/** A month nobody has come to yet has no column: it is said once under the table that there is nothing of it. */
const reached = computed(() => props.block.after.map((_, at) => at).filter((at) => props.block.rows.some(({ values }) => (values[at] ?? null) !== null)));
const later = computed(() => props.block.after.length - reached.value.length);
const rows = computed(() => props.block.rows.map((row) => ({
    began: formatBucket(row.began, props.block.every, locale.value, { long: true }),
    number: formatNumber(row.number, { locale: locale.value }),
    cells: reached.value.map((at) => {
        const metric = row.values[at] ?? null;

        return { at, metric, shade: shade(metric, at), text: metric === null ? null : isAvailable(metric) || isRange(metric) ? written(metric, { t, tn, locale: locale.value }) : t('enterprise.ground.notKnown') };
    }),
})));
const steps = computed(() => props.block.after.map((step) => (Number(step) === 0 ? t('enterprise.ground.atFirst') : tn(`enterprise.ground.after.${props.block.every}`, Number(step), { n: formatNumber(step, { locale: locale.value }) }))));
</script>

<template>
  <div class="cohorts">
    <div class="cohorts__scroll" tabindex="0" role="region" :aria-label="sentenceOf(block.title, locale)">
      <table>
        <thead>
          <tr>
            <th scope="col">{{ t('enterprise.ground.began') }}</th>
            <th scope="col" class="cohorts__end">{{ t('enterprise.ground.howMany') }}</th>
            <th v-for="at in reached" :key="at" scope="col" class="cohorts__end">{{ steps[at] }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in rows" :key="row.began">
            <th scope="row">{{ row.began }}</th>
            <td class="cohorts__end num">{{ row.number }}</td>
            <td v-for="cell in row.cells" :key="cell.at" class="cohorts__end" :class="`cohorts__cell--${cell.shade}`">
              <span v-if="cell.text === null" class="sr-only">{{ t('enterprise.ground.notYet') }}</span>
              <span v-else :class="{ 'cohorts__none': !isAvailable(cell.metric) && !isRange(cell.metric) }" class="figures">{{ cell.text }}</span>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <p v-if="later > 0" class="cohorts__later">{{ t('enterprise.ground.notYetSteps', { steps: isolateFigures(steps.find((_, at) => !reached.includes(at)) ?? '') }) }}</p>
    <WhyMissing :figures="block.rows.flatMap(({ values }, at) => values.filter(Boolean).map((metric) => ({ label: rows[at].began, metric })))" />
  </div>
</template>

<style scoped>
.cohorts { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
/* What is said only aloud is placed by its nearest place, and without one it would widen the page. */
.cohorts__scroll { position: relative; overflow-x: auto; }
.cohorts__scroll:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 2px; }
table { width: 100%; border-collapse: separate; border-spacing: 2px; font-size: var(--type-1); line-height: var(--leading-body); }
th { padding: var(--space-2) var(--space-2); font-weight: var(--weight-name); text-align: start; white-space: nowrap; color: var(--text-3); }
tbody th { color: var(--text); }
td { padding: var(--space-2) var(--space-2); white-space: nowrap; color: var(--text); border-radius: var(--corner-mark); }
.cohorts__end { text-align: var(--side-of-figures); }
.cohorts__none { color: var(--text-3); }
.cohorts__cell--1 { background: color-mix(in srgb, var(--teal-hue) 8%, var(--tile)); }
.cohorts__cell--2 { background: color-mix(in srgb, var(--teal-hue) 15%, var(--tile)); }
.cohorts__cell--3 { background: color-mix(in srgb, var(--teal-hue) 22%, var(--tile)); }
.cohorts__cell--4 { background: color-mix(in srgb, var(--teal-hue) 30%, var(--tile)); }
.cohorts__later { margin: 0; color: var(--text-3); font-size: var(--type-1); }
</style>

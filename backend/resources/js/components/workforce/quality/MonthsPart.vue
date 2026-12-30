<script setup>
/*
 * One measure over the months that are over, a column each from left to right: its share over it, what it was counted from under it, and the months one
 * version worked in under the name of that version. Nothing is drawn where a month has no share. Months that were counted in another way stand as outlines,
 * for they are not of one height with the others. In a small window the months are rows.
 */
import { computed, ref } from 'vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { countsOf, markOf, shareText } from '../../../lib/workforce/quality.js';
import { formatBucket, formatNumber } from '../../../lib/format.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import StateMark from '../shared/StateMark.vue';
import { theUsual } from '../../../lib/sameForAll.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** As `GET performance/{deployment}` tells them, the oldest first. */
    months: { type: Array, required: true },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.quality.months.${key}`, values);
const all = computed(() => new Map(props.months.flatMap(({ measures }) => measures).map((one) => [one.key, one])));
/** Opens on the first one a share is known of, so that something is drawn where there is anything. */
const chosen = ref(null);
const key = computed(() => (all.value.has(chosen.value) ? chosen.value : props.months.flatMap(({ measures }) => measures).find(({ share }) => share !== null)?.key ?? [...all.value.keys()][0] ?? null));
const about = computed(() => all.value.get(key.value) ?? null);
const options = computed(() => [...all.value.values()].map((one) => ({ value: one.key, label: inLocale(one, 'name', locale.value) })));
const rows = computed(() => props.months.map((month, id) => ({ id, ...month, measure: month.measures.find((one) => one.key === key.value) ?? null })).filter(({ measure }) => measure !== null));
/** The way of counting that holds now. */
const method = computed(() => rows.value.at(-1)?.method_version ?? null);
const usual = computed(() => theUsual(rows.value.map(({ measure }) => measure.state.code)));
const usualWord = computed(() => rows.value.find(({ measure }) => measure.state.code === usual.value)?.measure.state ?? null);
/** The months that follow each other under one version and one way of counting. */
const runs = computed(() => {
    const found = [];
    for (const row of rows.value) {
        const last = found.at(-1);
        if (last && last.version === row.version && last.method === row.method_version) last.months.push(row);
        else found.push({ version: row.version, method: row.method_version, isOther: row.method_version !== method.value, months: [row] });
    }

    return found;
});
const month = (row) => formatBucket(row.from, 'month', locale.value, { long: true });
</script>

<template>
  <div class="months">
    <div class="months__head">
      <UiField class="months__which" :label="word('which')" for-id="months-measure"><UiSelect id="months-measure" :model-value="key" :options="options" @update:model-value="(value) => { chosen = value; }" /></UiField>
      <p v-if="about">{{ inLocale(about, 'how', locale) }}</p>
    </div>
    <ol class="runs" :class="{ 'is-bad': about?.more_is_better === false }">
      <li v-for="(run, at) in runs" :key="at" :style="{ flexGrow: run.months.length }" :class="{ 'is-other': run.isOther }">
        <p class="runs__of"><strong>{{ word('version') }} {{ run.version === null ? t('strategy.parts.notKnown') : formatNumber(run.version, { locale }) }}</strong></p>
        <ol class="run">
          <li v-for="row in run.months" :key="row.id">
            <p class="run__share figures" :class="{ 'is-unknown': row.measure.share === null }">{{ shareText(row.measure.share, locale) ?? t('strategy.parts.notKnown') }}</p>
            <div class="run__bar" aria-hidden="true"><i v-if="row.measure.share !== null" :style="{ '--share': `${row.measure.share}%` }" /></div>
            <p class="run__month">{{ month(row) }}</p>
            <p v-if="countsOf(row.measure, t, locale)" class="run__counts">{{ isolateFigures(countsOf(row.measure, t, locale)) }}</p>
            <StateMark v-if="row.measure.state.code !== usual" class="run__state" :told="markOf('measure', row.measure.state)" />
          </li>
        </ol>
        <p v-if="run.isOther" class="runs__other">{{ word('otherWay') }}</p>
      </li>
    </ol>
    <p v-if="usualWord" class="months__usual">{{ t('legal.frame.mostRows', { state: saidIn(usualWord, locale) }) }}</p>
  </div>
</template>

<style scoped>
.months { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.months__head { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-2) var(--space-5); }
.months__which { flex: 1 1 280px; }
.months__head p { flex: 1 1 320px; margin: 0; padding-block-end: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.runs, .run { margin: 0; padding: 0; list-style: none; }
.runs { display: grid; gap: var(--space-5); }
.runs p { margin: 0; }
.runs__of { padding-block-end: var(--space-2); border-block-end: 1px solid var(--line); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.runs__of strong { font-weight: var(--weight-name); color: var(--text); }
.run { display: grid; gap: var(--space-4); padding-block-start: var(--space-3); }
.run > li { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; gap: var(--space-1) var(--space-3); }
.run__month { grid-row: 1; font-size: var(--type-2); line-height: var(--leading-body); }
.run__share { font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-figure); }
.run__share.is-unknown { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.run__bar { grid-column: 1 / -1; block-size: 14px; border-radius: var(--corner-pill); background: var(--rest); }
.run__bar:empty { background: none; box-shadow: inset 0 0 0 1.5px var(--edge); }
.run__bar i { display: block; inline-size: var(--share); block-size: 100%; border-radius: inherit; background: var(--teal-fill); }
.is-bad .run__bar i { background: var(--coral-fill); }
.is-other .run__bar i { background: none; box-shadow: inset 0 0 0 2px var(--teal); }
.is-bad .is-other .run__bar i { box-shadow: inset 0 0 0 2px var(--coral); }
.run__counts, .runs__other, .months__usual { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.months__usual { margin: 0; }
@media (min-width: 900px) {
    .months__which { flex-grow: 0; }
    .runs__other { padding-block-start: var(--space-2); }
    .runs { display: flex; gap: var(--space-4); }
    .runs > li { flex-basis: 0; min-inline-size: 0; }
    /* Time runs from left to right in both languages. */
    .runs:dir(rtl), .run:dir(rtl) { flex-direction: row-reverse; }
    .run { display: flex; gap: var(--space-2); padding-block-start: var(--space-4); }
    .run > li { flex: 1 1 0; grid-template-columns: minmax(0, 1fr); align-content: start; justify-items: center; text-align: center; min-inline-size: 0; }
    .run__month { grid-row: auto; font-size: var(--type-1); }
    .run__share { display: grid; align-items: end; min-block-size: calc(var(--type-3) * 1.4); }
    .run__bar { display: flex; align-items: end; inline-size: 100%; max-inline-size: 96px; block-size: 160px; border-radius: var(--corner-inner); }
    .run__bar i { inline-size: 100%; block-size: var(--share); }
}
</style>

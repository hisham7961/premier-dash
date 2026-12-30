<script setup>
/*
 * What an employee's work has held so far, a line for each measure of which something was counted: a bar where the server gives a share, with
 * its goal as a mark, and dots, so many of so many, where there were too few for one.
 */
import { computed } from 'vue';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { measured } from '../../../lib/workforce/quality.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The measures of one employee. Those where less is better are told on the page of its performance. */
    measures: { type: Array, required: true },
});
/** More dots than this are a line of full ones and say no more than the words. */
const MOST = 12;
const { t, locale } = useI18n();
const rows = computed(() => props.measures.filter((one) => one.more_is_better && one.denominator > 0 && one.numerator !== null).map((one) => ({
    key: one.key, name: inLocale(one, 'name', locale.value), said: measured(one, t, locale.value), isShort: one.numerator < one.denominator,
    dots: one.share === null && one.denominator <= MOST ? Array.from({ length: one.denominator }, (_, at) => at < one.numerator) : null,
    width: `${one.share ?? (one.numerator / one.denominator) * 100}%`, goal: one.share !== null && one.target !== null ? `${one.target}%` : null,
})));
</script>

<template>
  <ul class="record">
    <li v-for="one in rows" :key="one.key">
      <span class="record__name">{{ one.name }}</span>{{ ' ' }}<strong>{{ isolateFigures(one.said) }}</strong>
      <span v-if="one.dots" class="record__dots" aria-hidden="true"><i v-for="(isDone, at) in one.dots" :key="at" :class="{ 'is-done': isDone }" /></span>
      <span v-else class="record__bar" aria-hidden="true"><i :style="{ inlineSize: one.width }" /><b v-if="one.goal" :style="{ insetInlineStart: one.goal }" /></span>
    </li>
  </ul>
</template>

<style scoped>
.record { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 180px), 1fr)); gap: var(--space-4) var(--space-5); margin: 0; padding: 0; list-style: none; }
.record li { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; gap: var(--space-2); }
.record__name { font-size: var(--type-1); line-height: var(--leading-head); color: var(--text-2); }
.record strong { font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-figure); }
.record__dots, .record__bar { grid-column: 1 / -1; align-self: center; block-size: 12px; }
.record__dots { display: flex; gap: var(--space-1); }
.record__dots i { flex: 1 1 0; max-inline-size: 48px; border-radius: var(--corner-pill); box-shadow: inset 0 0 0 1.5px var(--edge); }
.record__dots .is-done { background: var(--teal-hue); box-shadow: none; }
.record__bar { position: relative; border-radius: var(--corner-pill); background: var(--rest); }
.record__bar i { display: block; block-size: 100%; border-radius: inherit; background: var(--teal-hue); }
.record__bar b { position: absolute; inset-block: calc(-1 * var(--space-1)); inline-size: 2px; background: var(--text); }
@media (max-width: 640px) { .record { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>

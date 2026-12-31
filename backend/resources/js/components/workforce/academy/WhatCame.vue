<script setup>
/*
 * What was before, what was expected and what came, as bars on one scale: what was expected is hatched because it did not happen,
 * what came is full. By how much they differ leads, beside the name of what was measured. A figure nobody has yet has no bar and is said to be not known, never nought.
 */
import { computed } from 'vue';
import Stretch from '../../marks/Stretch.vue';
import { amountOf, signOf } from '../../../lib/workforce/academy.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ lesson: { type: Object, required: true }, /** In a line of a list: without what was before. */ short: { type: Boolean, default: false } });

const { t, tn } = useI18n();
const word = (key) => t(`workforce.academy.lessons.${key}`);
/** Whether that is good hangs on the measure, so the difference has a sign and no colour. */
const difference = computed(() => {
    const { difference: its } = props.lesson;
    // Between two shares lie points: from 55 % to 61 % is no growth by 6 %.
    const isShare = its?.unit === '%';
    const amount = amountOf(isShare ? { ...its, unit: null } : its);
    const told = its && signOf(its.value) > 0 ? `+${amount}` : amount;

    return isShare ? tn('workforce.academy.lessons.points', Math.abs(Number(its.value)), { n: `\u2066${told}\u2069` }) : told;
});
const rows = computed(() => [
    ...(props.short || !props.lesson.before ? [] : [['before', props.lesson.before, 'rest']]), ['forecast', props.lesson.forecast, 'open'], ['observed', props.lesson.observed, 'full'],
].map(([key, one, look]) => ({ key, look, value: amountOf(one), size: one ? Math.abs(Number(one.value)) : null })));
const most = computed(() => Math.max(...rows.value.map(({ size }) => size ?? 0)));
const shareOf = ({ size }) => (size === null || most.value === 0 ? 0 : Math.max(size === 0 ? 0 : 1.5, (size / most.value) * 100));
</script>

<template>
  <!-- In a line of a list it stands inside a button, where only runs of words may stand. -->
  <span v-if="short" class="brief">
    <span v-for="one in rows" :key="one.key" class="brief__one"><span>{{ word(one.key) }}</span><span class="brief__way" aria-hidden="true"><Stretch v-if="shareOf(one) > 0" :look="one.look" :round="4" :style="{ inlineSize: `${shareOf(one)}%`, blockSize: '100%' }" /></span><bdi v-if="one.value" dir="auto">{{ one.value }}</bdi><span v-else>{{ word('notYet') }}</span></span>
    <span v-if="difference" class="sr-only">{{ word('difference') }} {{ difference }}</span>
  </span>
  <div v-else class="came">
    <div class="came__head">
      <p v-if="lesson.measure" class="came__measure" dir="auto">{{ lesson.measure }}</p>
      <dl class="came__apart"><div><dt>{{ word('difference') }}</dt><dd><bdi v-if="difference" dir="auto">{{ difference }}</bdi><span v-else class="came__none">{{ word('notYet') }}</span></dd></div></dl>
    </div>
    <dl class="came__bars">
      <div v-for="one in rows" :key="one.key"><dt>{{ word(one.key) }}</dt><dd><span class="came__way" aria-hidden="true"><Stretch v-if="shareOf(one) > 0" :look="one.look" :round="10" :style="{ inlineSize: `${shareOf(one)}%`, blockSize: '100%' }" /></span><bdi v-if="one.value" dir="auto">{{ one.value }}</bdi><span v-else class="came__none">{{ word('notYet') }}</span></dd></div>
    </dl>
  </div>
</template>

<style scoped>
.came { container-type: inline-size; display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.came dl, .came dd { margin: 0; }
/* The figures share one column, else a longer one would shorten its own way and the bars would stand on different scales. */
.came__bars { display: grid; grid-template-columns: minmax(0, 1fr) minmax(7.5rem, auto); gap: var(--space-3) var(--space-4); }
.came__bars > div, .came__bars dd { display: grid; grid-column: 1 / -1; grid-template-columns: subgrid; align-items: center; }
.came__bars dt { grid-column: 1 / -1; }
.came dt { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.came__way { display: block; block-size: 34px; }
.came bdi { font-size: var(--type-3); font-weight: var(--weight-name); font-variant-numeric: tabular-nums; white-space: nowrap; }
.came__bars bdi, .brief bdi { justify-self: end; }
.came__none { font-size: var(--type-1); color: var(--text-3); }
.came__head { display: flex; flex-wrap: wrap; align-items: end; justify-content: space-between; gap: var(--space-2) var(--space-5); margin-block-end: var(--space-2); }
.came__measure { margin: 0; font-size: var(--figure-middle); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.came__apart bdi { font-size: var(--type-5); white-space: normal; font-weight: var(--weight-lead); line-height: var(--leading-tight); }
@container (min-width: 384px) { .came__apart bdi { font-size: var(--type-6); } }
@container (min-width: 44rem) { .came__bars { grid-template-columns: 7rem minmax(0, 1fr) minmax(7.5rem, auto); } .came__bars dt { grid-column: 1; } .came__bars dd { grid-column: 2 / -1; } }
.brief { display: grid; grid-template-columns: 4.5rem minmax(0, 1fr) minmax(5rem, auto); gap: var(--space-1) var(--space-2); font-size: var(--type-0); color: var(--text-3); }
.brief__one { display: grid; grid-column: 1 / -1; grid-template-columns: subgrid; align-items: center; }
.brief__way { display: block; block-size: 10px; }
.brief bdi { color: var(--text); font-variant-numeric: tabular-nums; white-space: nowrap; }
</style>

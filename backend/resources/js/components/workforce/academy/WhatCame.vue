<script setup>
/* What was expected beside what came, and by how much they differ. A figure nobody has yet is said to be not known, never nought. */
import { computed } from 'vue';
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
    ...(props.short || !props.lesson.before ? [] : [['before', amountOf(props.lesson.before)]]), ['forecast', amountOf(props.lesson.forecast)], ['observed', amountOf(props.lesson.observed)], ['difference', difference.value],
]);
</script>

<template>
  <dl class="came" :class="{ 'came--short': short }">
    <div v-for="[key, value] in rows" :key="key" :class="`came__${key}`"><dt>{{ word(key) }}</dt><dd><bdi v-if="value" dir="auto">{{ value }}</bdi><span v-else>{{ word('notYet') }}</span></dd></div>
  </dl>
</template>

<style scoped>
.came { display: grid; grid-template-columns: repeat(auto-fit, minmax(9rem, 1fr)); gap: var(--space-3) var(--space-5); margin: 0; }
.came dt { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.came dd { margin: 0; font-size: var(--type-3); line-height: var(--leading-body); font-weight: 500; font-variant-numeric: tabular-nums; }
.came dd span { font-size: var(--type-1); font-weight: 400; color: var(--text-muted); }
.came--short { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: var(--space-1) var(--space-3); }
.came--short dd { font-size: var(--type-1); }
.came dd bdi { white-space: nowrap; }
.came--short dd { overflow-wrap: anywhere; }
@media (max-width: 420px) { .came--short { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>

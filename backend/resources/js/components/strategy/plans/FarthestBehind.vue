<script setup>
/* The key result that is farthest from where it should be today: where it stands, where it should, and what is wanted of it by when. */
import { computed } from 'vue';
import Tile from '../../layout/Tile.vue';
import { amountOf, figureOf } from '../../../lib/strategy/plans.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** A line of the scorecard, as `farthestBehind` finds it. */
    line: { type: Object, required: true },
    grips: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.plans.goals.${key}`, values);
const figures = computed(() => [
    { key: 'actual', says: figureOf(props.line.actual, props.line, locale.value) },
    { key: 'expected', says: figureOf(props.line.expected_now, props.line, locale.value) },
    { key: 'target', says: amountOf(props.line.target, props.line, locale.value), note: props.line.target_on ? word('by', { day: formatDate(props.line.target_on, locale.value) }) : null },
]);
</script>

<template>
  <Tile hue="amber" :title="word('farthest')" :wide="4" :grips="grips">
    <p class="far"><bdi>{{ line.name }}</bdi></p>
    <dl><div v-for="one in figures" :key="one.key"><dt>{{ word(one.key) }}</dt><dd>{{ isolateFigures(one.says) }}<small v-if="one.note">{{ isolateFigures(one.note) }}</small></dd></div></dl>
  </Tile>
</template>

<style scoped>
.far { margin: 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.far ~ dl { flex: 1 1 auto; display: grid; align-content: space-evenly; gap: var(--space-3); margin: var(--space-3) 0 0; }
dt, small { display: block; font-size: var(--type-1); font-weight: var(--weight-text); }
dd { margin: 0; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); overflow-wrap: anywhere; }
div:first-child > dd { font-size: var(--type-5); font-weight: var(--weight-lead); }
</style>

<script setup>
/*
 * An amount in its three parts, which are never told as one: what was charged is full, what is estimated hatched, what is held an outline.
 * One band as long as the amount, and under it each part by its name. A part there is none of has no piece and no name; one that nobody
 * knows keeps its name and says so.
 */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import Stretch from '../../marks/Stretch.vue';
import { digitsOfSpent, inDollars } from '../../../lib/workforce/cost.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `spent` of the server. */
    spent: { type: Object, required: true },
});
const { t } = useI18n();
const PARTS = [['charged', 'full'], ['estimated', 'open'], ['held', 'empty']];
const digits = computed(() => digitsOfSpent(props.spent));
const parts = computed(() => PARTS.filter(([key]) => props.spent[key] === null || Number(props.spent[key]) !== 0).map(([key, look]) => ({
    key, look, amount: Number(props.spent[key] ?? 0), label: t(`workforce.cost.parts.${key}`), metric: inDollars(props.spent[key], digits.value),
})));
const drawn = computed(() => {
    const known = parts.value.filter(({ amount }) => amount > 0);
    const all = known.reduce((sum, { amount }) => sum + amount, 0);

    return known.map((one) => ({ ...one, share: (one.amount / all) * 100 }));
});
</script>

<template>
  <div class="parts">
    <div v-if="drawn.length > 0" class="parts__band" aria-hidden="true"><Stretch v-for="one in drawn" :key="one.key" :look="one.look" hue="coral" :style="{ flexGrow: one.share }" /></div>
    <dl><div v-for="one in parts" :key="one.key"><dt>{{ one.label }}</dt><dd><FigureText :metric="one.metric" /></dd></div></dl>
  </div>
</template>

<style scoped>
.parts { display: grid; gap: var(--space-3); min-inline-size: 0; }
.parts__band { display: flex; gap: var(--space-1); block-size: 40px; }
.parts__band > * { flex: 1 1 0; min-inline-size: 14px; block-size: 100%; }
.parts dl { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-6); margin: 0; }
.parts dt { font-size: var(--type-1); line-height: var(--leading-head); color: var(--text-2); }
.parts dd { margin: 0; font-size: var(--type-3); font-weight: var(--weight-figure); }
</style>

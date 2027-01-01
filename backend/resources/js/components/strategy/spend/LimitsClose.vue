<script setup>
/* What the limits of a month are cut into: how much of each was taken today, how much one run may take, and what is expected by the end. Wanted seldom, so it is folded. */
import { computed } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import { amountIn } from '../../../lib/strategy/spend.js';
import { basisText } from '../../../lib/metric.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ units: { type: Array, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.spend.${key}`, values);
const amount = (unit, taken) => amountIn(unit, taken, t, locale.value);
const isTold = (expected) => expected.state !== 'unavailable';
const rows = computed(() => props.units.map(({ unit, day, run_most: run, expected }) => ({
    key: unit, name: word(`units.${unit}`), says: [
        day.most === null ? word('limits.todayOpen', { taken: amount(unit, day.taken) }) : word('limits.today', { taken: amount(unit, day.taken), most: amount(unit, day.most) }), run === null ? null : word('limits.oneRun', { most: amount(unit, run) }),
        isTold(expected) ? word('limits.due', { amount: amount(unit, expected.value) }) : null,
    ].filter(Boolean).join(' '),
})).filter(({ says }) => says));
/** By which method the month is foretold, or why it is not yet, said once beneath all of them. */
const method = computed(() => props.units.filter(({ expected }) => isTold(expected)).map(({ expected }) => basisText(expected, t, locale.value)).find(Boolean) ?? props.units.filter(({ expected }) => !isTold(expected)).map(({ expected }) => inLocale(expected, 'detail', locale.value))[0]);
</script>

<template>
  <FoldedPart v-if="rows.length > 0" :label="word('limits.close')">
    <dl class="close"><div v-for="one in rows" :key="one.key"><dt>{{ one.name }}</dt><dd>{{ isolateFigures(one.says) }}</dd></div></dl>
    <p class="note">{{ word('limits.note') }}</p>
    <p v-if="method" class="note">{{ method }}</p>
  </FoldedPart>
</template>

<style scoped>
.close { display: grid; gap: var(--space-2); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.close div { display: grid; grid-template-columns: minmax(0, 11rem) minmax(0, 1fr); gap: 0 var(--space-4); }
.close dt { font-weight: var(--weight-name); }
.close dd { margin: 0; color: var(--text-2); }
.note { margin: var(--space-3) 0 0; color: var(--text-3); font-size: var(--type-1); line-height: var(--leading-body); }
@media (max-width: 640px) { .close div { grid-template-columns: minmax(0, 1fr); } }
</style>

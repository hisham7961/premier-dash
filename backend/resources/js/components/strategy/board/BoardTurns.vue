<script setup>
/* What turns the order: which option would lead if one criterion counted for nothing, for half or for twice as much. */
import { computed } from 'vue';
import { asWritten } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ criterion, weight, first, turns, first_name }]`. */
    turns: { type: Array, required: true },
});
const { t } = useI18n();
const word = (key, values) => t(`strategy.board.turns.${key}`, values);
const HOW = { 0: 'none', 0.5: 'half', 2: 'twice' };
const criteria = computed(() => [...new Set(props.turns.map(({ criterion }) => criterion))]);
const nameOf = (criterion) => t(`strategy.board.criteria.${criterion}`);
const turning = computed(() => criteria.value.filter((criterion) => props.turns.some((one) => one.criterion === criterion && one.turns)));
const rows = computed(() => turning.value.map((criterion) => ({ criterion, name: nameOf(criterion), ways: Object.entries(HOW).sort(([one], [other]) => Number(one) - Number(other)).map(([weight, key]) => ({ key, one: props.turns.find((turn) => turn.criterion === criterion && Number(turn.weight) === Number(weight)) })).filter(({ one }) => one) })));
</script>

<template>
  <p v-if="rows.length === 0" class="turns">{{ isolateFigures(word('nothing')) }}</p>
  <dl v-for="row in rows" :key="row.criterion" class="turn">
    <dt>{{ row.name }}</dt>
    <dd v-for="way in row.ways" :key="way.key" :class="{ 'is-turned': way.one.turns }"><span>{{ word(way.key) }}</span><bdi>{{ asWritten(way.one.first_name ?? '') || word('nobody') }}</bdi><small v-if="way.one.turns">{{ word('turned') }}</small></dd>
  </dl>
</template>

<style scoped>
.turns { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.turn { margin: 0 0 var(--space-4); }
.turn dt { font-size: var(--type-3); font-weight: var(--weight-lead); }
.turn dd { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); gap: 0 var(--space-3); margin: 0; padding-block: var(--space-2); border-block-end: 1px solid var(--line); font-size: var(--type-1); line-height: var(--leading-body); }
.turn dd:last-child { border: 0; }
.turn span { color: var(--text-3); }
.turn small { grid-column: 2; color: var(--watch); font-size: var(--type-1); }
.is-turned bdi { font-weight: var(--weight-name); }
</style>

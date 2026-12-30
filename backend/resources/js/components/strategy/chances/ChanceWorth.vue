<script setup>
/*
 * What an opportunity may bring against what it costs, on one scale from nought: solid is the least of it, hatched as far as it may go. Where the
 * two are in different currencies, or one of them is not known, there is no scale and the sums stand alone. How it would be paid stands under them.
 */
import { computed } from 'vue';
import ChanceSide from './ChanceSide.vue';
import Tile from '../../layout/Tile.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Value, cost and financing, as `sidesOf` reads them; those nobody spoke of are left out. */
    sides: { type: Array, required: true },
    mayJudge: { type: Boolean, default: false },
});
defineEmits(['judge']);
const { t } = useI18n();
const HUES = { value: 'violet', cost: 'coral' };
const sums = computed(() => props.sides.filter(({ key, its }) => HUES[key] && its.low));
const most = computed(() => (sums.value.length === 2 && sums.value[0].its.currency === sums.value[1].its.currency ? Math.max(...sums.value.flatMap(({ its }) => [Number(its.low), Number(its.high ?? 0)])) : 0));
const share = (amount) => `${(Number(amount) / most.value) * 100}%`;
const lines = computed(() => props.sides.map((side) => ({ side, bar: most.value > 0 && HUES[side.key] && side.its.low ? { hue: HUES[side.key], low: share(side.its.low), more: side.its.high && Number(side.its.high) > Number(side.its.low) ? share(Number(side.its.high) - Number(side.its.low)) : null } : null })));
</script>

<template>
  <Tile :title="t('strategy.chances.worth.title')" :wide="12">
    <div class="worth">
      <div v-for="{ side, bar } in lines" :key="side.key" class="worth__one">
        <ChanceSide :side="side" :may-judge="mayJudge && side.its.state !== 'withheld'" @judge="$emit('judge', $event)" />
        <span v-if="bar" class="worth__bar" :class="`hue-${bar.hue}`" aria-hidden="true"><i :style="{ inlineSize: bar.low }" /><i v-if="bar.more" class="is-more" :style="{ inlineSize: bar.more }" /></span>
      </div>
    </div>
  </Tile>
</template>

<style scoped>
.worth { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.worth__one { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.worth__bar { display: flex; gap: var(--space-1); block-size: 28px; }
.worth__bar i { block-size: 100%; border-radius: var(--corner-mark); background: linear-gradient(var(--hue-lit, var(--hue)), var(--hue)); }
.worth__bar .is-more { background: repeating-linear-gradient(135deg, var(--hue) 0 2px, transparent 2px 6px); }
</style>

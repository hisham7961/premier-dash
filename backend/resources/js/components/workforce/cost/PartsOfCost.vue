<script setup>
/* An amount in its three parts, which are never told as one: what was charged, what is estimated, what is held. `drawn` lays them along one band. */
import { computed } from 'vue';
import FigureStrip from '../../FigureStrip.vue';
import Stretch from '../../marks/Stretch.vue';
import { digitsOfSpent, inDollars, shareOf } from '../../../lib/workforce/cost.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `spent` of the server. */
    spent: { type: Object, required: true },
    drawn: Boolean,
});
const { t } = useI18n();
const PARTS = [['charged', 'full'], ['estimated', 'open'], ['held', 'empty']];
const digits = computed(() => digitsOfSpent(props.spent));
const figures = computed(() => PARTS.map(([key]) => ({ key, label: t(`workforce.cost.parts.${key}`), metric: inDollars(props.spent[key], digits.value) })));
const band = computed(() => (props.drawn ? PARTS.map(([key, look]) => ({ key, look, share: shareOf(props.spent[key], props.spent.total) })).filter(({ share }) => share > 0) : []));
</script>

<template>
  <div v-if="drawn" class="parts">
    <span class="parts__band" aria-hidden="true"><Stretch v-for="one in band" :key="one.key" :look="one.look" hue="coral" :round="12" :style="{ flex: `${one.share} 1 0` }" /></span>
    <FigureStrip :figures="figures" />
  </div>
  <FigureStrip v-else :figures="figures" />
</template>

<style scoped>
.parts { display: grid; gap: var(--space-4); }
.parts__band { display: flex; gap: var(--space-1); block-size: var(--space-8); }
.parts__band > * { min-inline-size: var(--space-2); block-size: 100%; }
</style>

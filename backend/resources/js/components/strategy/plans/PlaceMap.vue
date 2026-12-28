<script setup>
/* Where we and others stand between two pairs of opposites. Only who has a place on both is drawn; the others are named with what is missing. */
import { computed } from 'vue';
import ChartFigure from '../ChartFigure.vue';
import SaidLines from '../SaidLines.vue';
import ScatterPlot from '../ScatterPlot.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatFacts, formatList } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ drawn: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.plans.map.${key}`, values);
const points = computed(() => props.drawn.drawn.map((one) => ({ key: one.item_id, name: one.name, across: one.x, up: one.y, group: one.is_us ? 'us' : 'others' })));
const axisOf = (axis) => ({
    label: axis.low && axis.high ? word('axis', { name: axis.name, low: axis.low, high: axis.high }) : formatFacts([axis.name, axis.low, axis.high], locale.value),
    kind: 'number', min: 0, max: 100, line: 50,
});
const groups = computed(() => ['us', 'others'].map((key) => ({ key, label: word(key) })));
</script>

<template>
  <div class="map">
    <ChartFigure v-if="points.length > 0" :title="word('title')" :says="word('says')" :method="[word('method')]">
      <ScatterPlot :points="points" :groups="groups" :across="axisOf(drawn.axes[0])" :up="axisOf(drawn.axes[1])" />
    </ChartFigure>
    <SaidLines v-if="drawn.missing.length > 0" :said="drawn.missing" :title="word('missing')" />
    <p v-if="drawn.not_drawn.length > 0">{{ word('notDrawn', { names: formatList(drawn.not_drawn.map(({ name }) => asWritten(name)), locale) }) }}</p>
  </div>
</template>

<style scoped>
.map { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.map p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>

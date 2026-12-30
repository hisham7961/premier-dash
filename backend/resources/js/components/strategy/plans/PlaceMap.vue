<script setup>
/*
 * Where we and others stand between two pairs of opposites, each by its name. Only who has a place on both is drawn; the others are named with
 * what is missing. What was given to each in figures stands in its own row under the map (`PointRows`).
 */
import { computed } from 'vue';
import ExplainNotes from '../../ExplainNotes.vue';
import Points from '../../charts/Points.vue';
import SaidLines from '../SaidLines.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatList, formatNumber, quantityDecimals } from '../../../lib/format.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ drawn: { type: Object, required: true } });
const narrow = useNarrow('bar');
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.plans.map.${key}`, values);
/** We are the larger body: how far the others stand from us is what is asked. */
const points = computed(() => props.drawn.drawn.map((one) => ({ key: one.item_id, name: one.name, across: one.x, up: one.y, group: one.is_us ? 'us' : 'others', wide: one.is_us ? 34 : 22 })));
const write = (value) => formatNumber(value, { locale: locale.value, decimals: quantityDecimals(value) });
/** The two opposites stand at the ends of their axis. In a hand there is no room for them there, and the axis names them. */
const axisOf = (axis) => {
    const ends = narrow.value ? {} : { 0: axis.low, 100: axis.high };

    return {
        name: narrow.value && axis.low && axis.high ? word('axis', { name: asWritten(axis.name), low: asWritten(axis.low), high: asWritten(axis.high) }) : asWritten(axis.name),
        kind: 'number', low: 0, high: 100, line: 50, write, tick: (value) => ends[value] ?? write(value),
    };
};
const groups = computed(() => ['us', 'others'].map((key) => ({ key, name: word(key) })));
</script>

<template>
  <div class="map">
    <template v-if="points.length > 0">
      <p class="map__says">{{ word('says') }}</p>
      <Points :items="points" :groups="groups" :across="axisOf(drawn.axes[0])" :up="axisOf(drawn.axes[1])" :label="word('title')" :height="narrow ? 360 : 460" bare />
      <ExplainNotes :title="t('strategy.parts.chart.method')" :notes="[word('method')]" />
    </template>
    <SaidLines v-if="drawn.missing.length > 0" :said="drawn.missing" :title="word('missing')" />
    <p v-if="drawn.not_drawn.length > 0">{{ word('notDrawn', { names: formatList(drawn.not_drawn.map(({ name }) => asWritten(name)), locale) }) }}</p>
  </div>
</template>

<style scoped>
.map { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.map p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>

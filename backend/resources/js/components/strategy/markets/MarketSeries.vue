<script setup>
/* One measure of a market over its years, a picture for each source. Two sources are never joined into one line. */
import { computed, ref, watch } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import ChartFigure from '../ChartFigure.vue';
import ForecastChart from '../../ForecastChart.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { labelOf } from '../../../lib/strategy/markets.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({
    market: { type: [Number, String], required: true },
    /** The measures there is a number of: `[{ value, label }]`. */
    measures: { type: Array, required: true },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.markets.series.${key}`, values);
const measure = ref(null);
watch(() => props.measures, (all) => { if (!all.some(({ value }) => value === measure.value)) measure.value = (all.find(({ value }) => ['population', 'economy_growth', 'market_growth'].includes(value)) ?? all[0])?.value ?? null; }, { immediate: true });
const options = computed(() => props.measures.map((one) => ({ value: one.value, label: labelOf(one, locale.value) })));
const series = useStrategyResource((ask) => ask(`/markets/${props.market}/series`, { measure: measure.value }), { ready: () => measure.value !== null, also: () => [props.market, measure.value] });

const unitOf = (line, unit) => line.currency ?? (unit === 'percent' ? '%' : unit === 'count' ? null : t(`strategy.markets.unitNames.${unit}`));
const lines = computed(() => (series.data.value?.data.lines ?? []).map((line, at) => ({
    key: at, line, unit: unitOf(line, series.data.value.data.unit), isLong: line.outlook.history.length > 1,
    title: line.source_name ?? word('noSource'), how: line.outlook.projection ? inLocale(line.outlook.projection, line.outlook.projection.available ? 'methodology' : 'reason', locale.value) : null,
})));
</script>

<template>
  <CenterRegion :title="word('title')" :subtitle="word('subtitle')" :resource="series" :is-empty="() => lines.length === 0" :empty="word('none')">
    <template #actions>
      <UiField class="measure" :label="word('measure')" for-id="market-measure"><UiSelect id="market-measure" :options="options" :model-value="measure ?? ''" @update:model-value="measure = $event" /></UiField>
    </template>
    <div class="lines">
      <template v-for="one in lines" :key="one.key">
        <ChartFigure v-if="one.isLong" :title="one.title" :says="one.line.definition" :unit="one.unit" :method="[word('own'), one.how].filter(Boolean)">
          <ForecastChart :history="one.line.outlook.history" :points="one.line.outlook.points" :label="one.title" :currency="one.line.currency" :currency-decimals="0" grain="year" :height="240" />
          <p v-if="one.line.outlook.points.length > 0" class="lines__short">{{ word('estimated') }}</p>
        </ChartFigure>
        <p v-else class="lines__short"><b><bdi>{{ one.title }}</bdi></b> {{ word('oneYear') }}</p>
      </template>
    </div>
  </CenterRegion>
</template>

<style scoped>
.measure { min-width: 14rem; }
.lines { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.lines__short { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.lines__short b { color: var(--text); }
</style>

<script setup>
/*
 * One number of a market over its years, under the number that is read: a picture for each source, and two sources are never joined into
 * one line. A number that is known for no more than one year has no picture, and a source that gives a single one says so.
 */
import { computed } from 'vue';
import ChartFigure from '../ChartFigure.vue';
import ForecastChart from '../../ForecastChart.vue';
import ResourceState from '../../ResourceState.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({
    market: { type: [Number, String], required: true },
    /** The code of the number that is read. */
    measure: { type: String, required: true },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.markets.series.${key}`, values);
const series = useStrategyResource((ask) => ask(`/markets/${props.market}/series`, { measure: props.measure }), { also: () => [props.market, props.measure] });

const unitOf = (line, unit) => line.currency ?? (unit === 'percent' ? '%' : unit === 'count' ? null : t(`strategy.markets.unitNames.${unit}`));
const lines = computed(() => (series.data.value?.data.lines ?? []).map((line, at) => ({
    key: at, line, unit: unitOf(line, series.data.value.data.unit), isLong: line.outlook.history.length > 1,
    title: line.source_name ?? word('noSource'), how: line.outlook.projection ? inLocale(line.outlook.projection, line.outlook.projection.available ? 'methodology' : 'reason', locale.value) : null,
})));
/** What has no picture asks for no room while it is looked for: the number itself is there already. */
const isDrawn = computed(() => lines.value.length > 0 || !['loading', 'idle', 'ready'].includes(series.state.value));
</script>

<template>
  <ResourceState v-if="isDrawn" :resource="series" :rows="2">
    <div class="lines">
      <template v-for="one in lines" :key="one.key">
        <ChartFigure v-if="one.isLong" :title="`${word('title')}: ${one.title}`" :says="lines.length > 1 ? one.line.definition : null" :unit="one.unit" :method="[word('own'), one.how].filter(Boolean)">
          <ForecastChart :history="one.line.outlook.history" :points="one.line.outlook.points" :label="one.title" :currency="one.line.currency" :currency-decimals="0" grain="year" :height="220" />
          <p v-if="one.line.outlook.points.length > 0" class="lines__short">{{ word('estimated') }}</p>
        </ChartFigure>
        <p v-else class="lines__short"><b><bdi>{{ one.title }}</bdi></b> {{ word('oneYear') }}</p>
      </template>
    </div>
  </ResourceState>
</template>

<style scoped>
.lines { --box-inset: 0px; --box-ground: transparent; display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); margin-block-start: var(--space-3); }
.lines .lines__short { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.lines__short b { color: var(--text); }
</style>

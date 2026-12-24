<script setup>
/* The figure behind an incident, month after month. A month that is not over is drawn as one. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import ChartFigure from '../ChartFigure.vue';
import TrendChart from '../../TrendChart.vue';
import { courseOf, nameOf } from '../../../lib/strategy/guard.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({ incident: { type: Number, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.guard.incident.${key}`, values);
const asked = useStrategyResource((ask) => ask(`/guard/incidents/${props.incident}/course`), { also: () => props.incident });
const course = computed(() => asked.data.value?.data ?? null);
const drawn = computed(() => (course.value ? courseOf(course.value) : null));
const says = computed(() => [
    word(drawn.value.partialFrom === null ? 'courseSays' : 'coursePart', { day: formatDate(drawn.value.until, locale.value) }),
    ...(course.value.of_all ? [word('courseAll')] : []),
]);
const unit = computed(() => drawn.value.currency ?? (['percent', 'percentage'].includes(course.value.kind) ? '%' : null));
</script>

<template>
  <CenterRegion :title="word('course')" :resource="asked" :is-empty="(answer) => answer.data === null" :empty="word('courseNone')" :rows="5">
    <ChartFigure :title="nameOf(course, locale)" :says="says" :unit="unit">
      <TrendChart :points="drawn.points" :currency="drawn.currency" :decimals="drawn.decimals" :partial-from="drawn.partialFrom" :label="nameOf(course, locale)" grain="month" />
    </ChartFigure>
  </CenterRegion>
</template>

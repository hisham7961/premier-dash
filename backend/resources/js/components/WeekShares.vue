<script setup>
/*
 * What each day of the week carries of a period: the one thing a row of days cannot say of itself.
 *
 * `week` is what `CalendarHeatmap` worked out from the days it drew, so the shares and the squares are of one answer
 * and the page asks once. Only a share is written, never an amount.
 */
import { computed } from 'vue';
import Bars from './charts/Bars.vue';
import Tile from './layout/Tile.vue';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    /** `[{ key, name, value }]`, the business week from its first day. */
    week: { type: Array, required: true },
    wide: { type: Number, default: 4 },
});

const { t, locale } = useI18n();
/** The weekday that carries most is the one the eye is led to. */
const most = computed(() => props.week.reduce((best, day) => (best === null || Number(day.value) > Number(best.value) ? day : best), null)?.key ?? null);
/** A share in whole per cent: beyond that a weekday's share is measured by the calendar and not by the trade. */
const sharePercent = (share) => new Intl.NumberFormat(locale.value === 'ar' ? 'ar' : 'en', { style: 'percent', maximumFractionDigits: 0 }).format(Number(share) / 100);
</script>

<template>
  <Tile class="week" :title="t('heatmap.byWeekday')" :wide="wide">
    <Bars :at="most" :items="week" :label="t('heatmap.byWeekday')" kind="percent" :write="sharePercent" bare />
  </Tile>
</template>

<style scoped>
/* A weekday is one word: its bar takes the room a long name would want. */
.week :deep(.bars__list) { grid-template-columns: [name] auto [track] minmax(0, 1fr) [figure] auto; column-gap: var(--space-3); }
.week :deep(.bars__row) { min-block-size: 32px; padding-block: 0; }
.week :deep(.bars__track) { grid-column: track; grid-row: 1; block-size: 14px; }
</style>

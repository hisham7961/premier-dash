<script setup>
/*
 * Period-over-period change. Carries the arrow AND the sign AND the words, so direction is
 * never conveyed by colour alone.
 */
import { computed } from 'vue';
import { formatPercent, directionGlyph, decimalSign } from '../lib/money.js';
import { isAvailable } from '../lib/metric.js';
import { changeTone } from '../lib/metric.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    percent: { type: Object, default: null },
    /** 'up' | 'down' | 'flat', where the payload carries it beside the percentage. */
    direction: { type: String, default: null },
    /** For figures where a rise is bad — overdue receivables, operating expenses. */
    inverted: { type: Boolean, default: false },
    onDark: { type: Boolean, default: false },
    showLabel: { type: Boolean, default: false },
});

const { t, locale } = useI18n();

const available = computed(() => isAvailable(props.percent));
const tone = computed(() => changeTone(props.percent, { inverted: props.inverted, direction: props.direction }));
/*
 * Two shapes reach this badge. The KPI calculator records the direction inside the metric's
 * own meta; the comparison engine returns it beside the percentage, in a Delta. Either is
 * read, and failing both the sign of the figure itself decides — a badge that printed a
 * flat dash over a −19% fall, as this one once did, is worse than no badge.
 */
const glyph = computed(() => {
    const stated = props.direction ?? props.percent?.meta?.direction;
    if (stated) return directionGlyph(stated);
    const sign = decimalSign(props.percent?.value);
    return directionGlyph(sign > 0 ? 'up' : sign < 0 ? 'down' : 'flat');
});
const text = computed(() => formatPercent(props.percent?.value, { locale: locale.value, signed: true }));
</script>

<template>
    <span v-if="available" class="change" :class="[`change--${tone}`, { 'change--dark': onDark }]">
        <span class="change__glyph" aria-hidden="true">{{ glyph }}</span>
        <span class="num">{{ text }}</span>
        <span v-if="showLabel" class="change__label">{{ t('metric.vsPrevious') }}</span>
    </span>
</template>

<style scoped>
.change {
    display: inline-flex;
    align-items: baseline;
    gap: 4px;
    font-size: 13px;
    font-weight: 600;
}
.change__glyph {
    font-size: 9px;
}
.change__label {
    color: var(--text-muted);
    font-weight: 450;
    font-size: 12.5px;
}
.change--positive { color: var(--positive-text); }
.change--danger { color: var(--danger-text); }
.change--neutral { color: var(--text-muted); }
/*
 * On the dashboard's dark hero the light theme's own text colours are the wrong way round:
 * #b91c1c on indigo measures 2.2:1. The hero is dark whichever theme is on, so it takes
 * the light-on-dark pair outright.
 */
.change--dark.change--positive { color: #34d399; }
.change--dark.change--danger { color: #fca5a5; }
.change--dark.change--neutral { color: rgba(255, 255, 255, 0.7); }
.change--dark .change__label { color: rgba(255, 255, 255, 0.7); }
</style>

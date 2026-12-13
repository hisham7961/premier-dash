<script setup>
/*
 * Period-over-period change. Carries the arrow AND the sign AND the words, so direction is
 * never conveyed by colour alone.
 */
import { computed } from 'vue';
import { formatPercent, directionGlyph } from '../lib/money.js';
import { isAvailable } from '../lib/metric.js';
import { changeTone } from '../lib/metric.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    percent: { type: Object, default: null },
    /** For figures where a rise is bad — overdue receivables, operating expenses. */
    inverted: { type: Boolean, default: false },
    onDark: { type: Boolean, default: false },
    showLabel: { type: Boolean, default: false },
});

const { t, locale } = useI18n();

const available = computed(() => isAvailable(props.percent));
const tone = computed(() => changeTone(props.percent, { inverted: props.inverted }));
const glyph = computed(() => directionGlyph(props.percent?.meta?.direction));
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
.change--positive { color: var(--positive); }
.change--danger { color: var(--danger); }
.change--neutral { color: var(--text-muted); }
.change--dark.change--neutral { color: rgba(255, 255, 255, 0.7); }
.change--dark .change__label { color: rgba(255, 255, 255, 0.7); }
</style>

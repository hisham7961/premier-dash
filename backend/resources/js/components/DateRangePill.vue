<script setup>
/* The date-range pill with a calendar glyph, placed opposite the hero metric. */
import { computed } from 'vue';
import { useFilterStore } from '../stores/filters.js';
import { useI18n } from '../i18n/index.js';
import { formatDate } from '../lib/format.js';

defineProps({ onDark: { type: Boolean, default: false } });
defineEmits(['open']);

const filters = useFilterStore();
const { t, locale } = useI18n();

const label = computed(() => {
    if (filters.range !== 'custom') return t(`range.${filters.range}`);
    if (!filters.start || !filters.end) return t('range.custom');
    return `${formatDate(filters.start, locale.value)} – ${formatDate(filters.end, locale.value)}`;
});
</script>

<template>
    <button type="button" class="pill" :class="{ 'pill--dark': onDark }" @click="$emit('open')">
        <span aria-hidden="true" class="pill__glyph">&#128197;</span>
        <span>{{ label }}</span>
        <span aria-hidden="true" class="pill__caret">&#9662;</span>
    </button>
</template>

<style scoped>
.pill {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 7px 14px;
    border-radius: 999px;
    border: 1px solid var(--border-strong);
    background: var(--surface);
    color: var(--text);
    font: inherit;
    font-size: 13.5px;
    font-weight: 600;
    cursor: pointer;
    min-height: 36px;
}
.pill--dark {
    background: var(--surface-on-brand);
    border-color: var(--border-on-brand);
    color: var(--text-on-brand);
}
.pill:hover {
    border-color: var(--brand-500);
}
.pill--dark:hover {
    background: var(--surface-on-brand-hover);
    border-color: var(--border-on-brand-hover);
}
.pill__glyph { font-size: 14px; }
.pill__caret { font-size: 10px; opacity: 0.8; }
</style>
